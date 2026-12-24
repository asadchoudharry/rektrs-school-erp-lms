<?php

namespace App\Domain\Sis\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Sis\Models\Guardian;
use App\Domain\Sis\Models\Household;
use App\Domain\Sis\Models\Student;
use App\Domain\Sis\Models\StudentProfileCorrectionRequest;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class DecideStudentProfileCorrection
{
    public function handle(
        User $actor,
        StudentProfileCorrectionRequest $correction,
        string $decision,
        ?string $decisionReason,
    ): StudentProfileCorrectionRequest {
        Gate::forUser($actor)->authorize('sis.students.profile.approve');
        if (! in_array($decision, ['approved', 'rejected'], true)) {
            throw ValidationException::withMessages(['decision' => 'The correction decision must be approved or rejected.']);
        }

        return DB::transaction(function () use ($actor, $correction, $decision, $decisionReason): StudentProfileCorrectionRequest {
            $correction = StudentProfileCorrectionRequest::query()->lockForUpdate()->findOrFail($correction->getKey());
            if ($correction->status !== 'pending') {
                throw ValidationException::withMessages(['correction' => 'Only a pending profile correction may be decided.']);
            }
            if ($correction->requested_by === $actor->getKey()) {
                throw ValidationException::withMessages(['actor' => 'Maker-checker requires a different profile-correction approver.']);
            }

            if ($decision === 'rejected') {
                $correction->update([
                    'status' => 'rejected',
                    'decided_by' => $actor->getKey(),
                    'decided_at' => now(),
                    'decision_reason' => $decisionReason,
                ]);
                $this->audit($actor, $correction, 'rejected');

                return $correction->refresh();
            }

            $student = Student::query()->lockForUpdate()->findOrFail($correction->student_id);
            if ((int) $student->profile_version !== (int) $correction->expected_student_version) {
                throw ValidationException::withMessages(['student' => 'The student profile changed after this correction was requested.']);
            }

            /** @var array<string, mixed> $changes */
            $changes = $correction->changes_ciphertext;
            $studentChanges = $this->studentChanges($changes);
            if ($studentChanges !== []) {
                $this->guardStudentIdentity($student, $studentChanges);
                $student->update($studentChanges + ['profile_version' => $student->profile_version + 1]);
            }

            if ($correction->guardian_id !== null) {
                $guardian = Guardian::query()->lockForUpdate()->findOrFail($correction->guardian_id);
                if ((int) $guardian->profile_version !== (int) $correction->expected_guardian_version) {
                    throw ValidationException::withMessages(['guardian' => 'The guardian profile changed after this correction was requested.']);
                }
                $guardianChanges = $this->guardianChanges($changes, $guardian);
                if ($guardianChanges !== []) {
                    $guardian->update($guardianChanges + ['profile_version' => $guardian->profile_version + 1]);
                }
            }

            if ($correction->household_id !== null) {
                $household = Household::query()->lockForUpdate()->findOrFail($correction->household_id);
                if ((int) $household->profile_version !== (int) $correction->expected_household_version) {
                    throw ValidationException::withMessages(['household' => 'The household changed after this correction was requested.']);
                }
                $householdChanges = array_filter([
                    'display_name' => $changes['household_name'] ?? null,
                    'primary_language' => $changes['primary_language'] ?? null,
                ], fn ($value, string $key): bool => array_key_exists($key === 'display_name' ? 'household_name' : 'primary_language', $changes), ARRAY_FILTER_USE_BOTH);
                if ($householdChanges !== []) {
                    $household->update($householdChanges + ['profile_version' => $household->profile_version + 1]);
                }
            }

            $student->refresh();
            $afterChecksum = $this->currentChecksum($correction, $student);
            if (! hash_equals($correction->proposed_checksum, $afterChecksum)) {
                throw ValidationException::withMessages(['correction' => 'The applied profile does not match the approved correction payload.']);
            }

            $correction->update([
                'status' => 'approved',
                'decided_by' => $actor->getKey(),
                'decided_at' => now(),
                'decision_reason' => $decisionReason,
                'after_checksum' => $afterChecksum,
            ]);
            $this->audit($actor, $correction, 'approved');

            return $correction->refresh();
        }, attempts: 3);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function studentChanges(array $changes): array
    {
        $mapped = [];
        foreach (['given_name', 'middle_name', 'family_name', 'date_of_birth', 'gender'] as $field) {
            if (array_key_exists($field, $changes)) {
                $mapped[$field] = $changes[$field];
            }
        }
        if (array_key_exists('student_email', $changes)) {
            $mapped['email_ciphertext'] = $changes['student_email'];
            $mapped['email_hash'] = $changes['student_email'] === null ? null : hash('sha256', (string) $changes['student_email']);
        }
        if (array_key_exists('student_phone', $changes)) {
            $mapped['phone_ciphertext'] = $changes['student_phone'];
            $mapped['phone_hash'] = $changes['student_phone'] === null ? null : hash('sha256', (string) $changes['student_phone']);
        }

        return $mapped;
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function guardianChanges(array $changes, Guardian $guardian): array
    {
        $mapped = [];
        foreach (['guardian_given_name' => 'given_name', 'guardian_family_name' => 'family_name'] as $source => $target) {
            if (array_key_exists($source, $changes)) {
                $mapped[$target] = $changes[$source];
            }
        }
        foreach (['guardian_email' => 'email', 'guardian_phone' => 'phone'] as $source => $kind) {
            if (! array_key_exists($source, $changes)) {
                continue;
            }
            $value = $changes[$source];
            $hash = $value === null ? null : hash('sha256', (string) $value);
            if ($hash !== null) {
                DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [
                    'guardian-profile-contact:'.app(TenantContext::class)->tenantId().":{$kind}:{$hash}",
                ]);
                $collision = Guardian::query()
                    ->whereKeyNot($guardian->getKey())
                    ->where("{$kind}_hash", $hash)
                    ->lockForUpdate()
                    ->exists();
                if ($collision) {
                    throw ValidationException::withMessages([$source => 'This guardian contact belongs to another profile and requires duplicate reconciliation.']);
                }
            }
            $mapped["{$kind}_ciphertext"] = $value;
            $mapped["{$kind}_hash"] = $hash;
        }

        return $mapped;
    }

    /** @param array<string, mixed> $changes */
    private function guardStudentIdentity(Student $student, array &$changes): void
    {
        $identityFields = ['given_name', 'middle_name', 'family_name', 'date_of_birth'];
        if (array_intersect(array_keys($changes), $identityFields) === []) {
            return;
        }

        $rawName = trim(implode(' ', array_filter([
            $changes['given_name'] ?? $student->given_name,
            array_key_exists('middle_name', $changes) ? $changes['middle_name'] : $student->middle_name,
            array_key_exists('family_name', $changes) ? $changes['family_name'] : $student->family_name,
        ], fn ($value): bool => $value !== null && $value !== '')));
        $name = mb_strtolower(preg_replace('/\s+/u', ' ', $rawName) ?? $rawName);
        $dob = array_key_exists('date_of_birth', $changes)
            ? $changes['date_of_birth']
            : $this->dateString($student->date_of_birth);
        $identityHash = hash('sha256', implode('|', [
            app(TenantContext::class)->tenantId(),
            $student->institution_id,
            $name,
            (string) $dob,
        ]));
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["student-identity:{$identityHash}"]);
        $collision = Student::query()
            ->whereKeyNot($student->getKey())
            ->where('institution_id', $student->institution_id)
            ->where('student_identity_hash', $identityHash)
            ->lockForUpdate()
            ->exists();
        if ($collision) {
            throw ValidationException::withMessages(['student' => 'The corrected identity matches another student and requires duplicate reconciliation.']);
        }
        $changes['student_identity_hash'] = $identityHash;
    }

    private function currentChecksum(StudentProfileCorrectionRequest $correction, Student $student): string
    {
        $guardian = $correction->guardian_id === null ? null : Guardian::query()->findOrFail($correction->guardian_id);
        $household = $correction->household_id === null ? null : Household::query()->findOrFail($correction->household_id);
        $values = [
            'given_name' => $student->given_name,
            'middle_name' => $student->middle_name,
            'family_name' => $student->family_name,
            'date_of_birth' => $this->dateString($student->date_of_birth),
            'gender' => $student->gender,
            'student_email' => $student->email_ciphertext,
            'student_phone' => $student->phone_ciphertext,
            'guardian_given_name' => $guardian?->given_name,
            'guardian_family_name' => $guardian?->family_name,
            'guardian_email' => $guardian?->email_ciphertext,
            'guardian_phone' => $guardian?->phone_ciphertext,
            'household_name' => $household?->display_name,
            'primary_language' => $household?->primary_language,
        ];
        /** @var list<string> $changeKeys */
        $changeKeys = $correction->change_keys;
        $values = array_intersect_key($values, array_flip($changeKeys));
        ksort($values, SORT_STRING);

        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    private function audit(User $actor, StudentProfileCorrectionRequest $correction, string $decision): void
    {
        AuditEvent::query()->create([
            'tenant_id' => app(TenantContext::class)->tenantId(),
            'actor_id' => $actor->getKey(),
            'action' => "sis.student.profile_correction.{$decision}",
            'aggregate_type' => 'student_profile_correction',
            'aggregate_id' => $correction->getKey(),
            'before' => ['checksum' => $correction->before_checksum],
            'after' => ['checksum' => $correction->after_checksum ?? $correction->before_checksum],
            'metadata' => [
                'student_id' => $correction->student_id,
                'change_keys' => $correction->change_keys,
                'maker_checker_enforced' => true,
            ],
            'occurred_at' => now(),
        ]);
    }

    private function dateString(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return $value === null ? null : (string) $value;
    }
}
