<?php

namespace App\Domain\Sis\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Sis\Models\Guardian;
use App\Domain\Sis\Models\Household;
use App\Domain\Sis\Models\Student;
use App\Domain\Sis\Models\StudentProfileCorrectionRequest;
use App\Domain\Sis\Support\StudentProfileCorrectionFingerprint;
use App\Models\User;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RequestStudentProfileCorrection
{
    /**
     * @param  array<string, mixed>  $input
     * @return array{correction:StudentProfileCorrectionRequest,replayed:bool}
     */
    public function handle(User $actor, string $studentId, array $input, string $idempotencyKey): array
    {
        Gate::forUser($actor)->authorize('sis.students.profile.correct');
        $this->assertInput($input, $idempotencyKey);

        $context = app(TenantContext::class);
        $tenantId = $context->tenantId();
        $institutionId = $context->institutionId();
        $requestKeyHash = hash('sha256', $idempotencyKey);
        $fingerprint = StudentProfileCorrectionFingerprint::make($tenantId, $studentId, $input);

        return DB::transaction(function () use (
            $actor,
            $fingerprint,
            $input,
            $institutionId,
            $requestKeyHash,
            $studentId,
            $tenantId,
        ): array {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [
                "sis-profile-correction-request:{$tenantId}:{$requestKeyHash}",
            ]);

            $existing = StudentProfileCorrectionRequest::query()
                ->where('request_key_hash', $requestKeyHash)
                ->lockForUpdate()
                ->first();
            if ($existing !== null) {
                if ($existing->student_id !== $studentId || ! hash_equals($existing->request_fingerprint, $fingerprint)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'This idempotency key was already used for a different correction request.',
                    ]);
                }

                return ['correction' => $existing, 'replayed' => true];
            }

            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [
                "sis-profile-correction-student:{$tenantId}:{$studentId}",
            ]);
            $student = Student::query()
                ->where('institution_id', $institutionId)
                ->lockForUpdate()
                ->findOrFail($studentId);
            if ($student->status === 'inactive') {
                throw ValidationException::withMessages([
                    'student' => 'An inactive identity alias cannot receive profile corrections; open the canonical student.',
                ]);
            }

            if ((int) $student->profile_version !== (int) $input['expected_student_version']) {
                throw ValidationException::withMessages([
                    'expected_student_version' => 'The student profile changed after this screen was loaded.',
                ]);
            }

            $guardian = $this->lockedGuardian($student, $input);
            $household = $this->lockedHousehold($student, $input);
            /** @var array<string, mixed> $requestedChanges */
            $requestedChanges = $input['changes'];
            $changes = $this->normalizeChanges($requestedChanges);
            $before = $this->snapshot($student, $guardian, $household, array_keys($changes));
            $proposed = array_replace($before, $changes);
            if ($before === $proposed) {
                throw ValidationException::withMessages([
                    'changes' => 'The proposed profile values do not change the current record.',
                ]);
            }

            $pending = StudentProfileCorrectionRequest::query()
                ->where('student_id', $student->getKey())
                ->where('status', 'pending')
                ->lockForUpdate()
                ->exists();
            if ($pending) {
                throw ValidationException::withMessages([
                    'student' => 'This student already has a pending profile correction.',
                ]);
            }

            $correction = StudentProfileCorrectionRequest::query()->create([
                'institution_id' => $institutionId,
                'student_id' => $student->getKey(),
                'guardian_id' => $guardian?->getKey(),
                'household_id' => $household?->getKey(),
                'request_key_hash' => $requestKeyHash,
                'request_fingerprint' => $fingerprint,
                'expected_student_version' => (int) $input['expected_student_version'],
                'expected_guardian_version' => $guardian === null ? null : (int) $input['expected_guardian_version'],
                'expected_household_version' => $household === null ? null : (int) $input['expected_household_version'],
                'change_keys' => array_keys($changes),
                'changes_ciphertext' => $changes,
                'reason' => trim((string) $input['reason']),
                'evidence_checksum' => (string) $input['evidence_checksum'],
                'before_checksum' => $this->checksum($before),
                'proposed_checksum' => $this->checksum($proposed),
                'status' => 'pending',
                'requested_by' => $actor->getKey(),
                'requested_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'sis.student.profile_correction.requested',
                'aggregate_type' => 'student_profile_correction',
                'aggregate_id' => $correction->getKey(),
                'before' => ['checksum' => $correction->before_checksum],
                'after' => ['checksum' => $correction->proposed_checksum],
                'metadata' => [
                    'student_id' => $student->getKey(),
                    'change_keys' => $correction->change_keys,
                    'maker_checker_required' => true,
                ],
                'occurred_at' => now(),
            ]);

            return ['correction' => $correction, 'replayed' => false];
        }, attempts: 3);
    }

    /** @param array<string, mixed> $input */
    private function lockedGuardian(Student $student, array $input): ?Guardian
    {
        if (! isset($input['guardian_id'])) {
            return null;
        }

        $guardian = Guardian::query()
            ->whereKey($input['guardian_id'])
            ->whereHas('students', fn ($query) => $query->whereKey($student->getKey()))
            ->lockForUpdate()
            ->firstOrFail();
        if ((int) $guardian->profile_version !== (int) $input['expected_guardian_version']) {
            throw ValidationException::withMessages([
                'expected_guardian_version' => 'The guardian profile changed after this screen was loaded.',
            ]);
        }

        return $guardian;
    }

    /** @param array<string, mixed> $input */
    private function lockedHousehold(Student $student, array $input): ?Household
    {
        if (! isset($input['expected_household_version'])) {
            return null;
        }
        if ($student->household_id === null) {
            throw ValidationException::withMessages(['household' => 'This student has no household to correct.']);
        }

        $household = Household::query()->lockForUpdate()->findOrFail($student->household_id);
        if ((int) $household->profile_version !== (int) $input['expected_household_version']) {
            throw ValidationException::withMessages([
                'expected_household_version' => 'The household changed after this screen was loaded.',
            ]);
        }

        return $household;
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function normalizeChanges(array $changes): array
    {
        foreach ($changes as $key => $value) {
            if (is_string($value)) {
                $value = trim($value);
            }
            if (in_array($key, ['student_email', 'guardian_email'], true) && is_string($value)) {
                $value = mb_strtolower($value);
            }
            if (in_array($key, ['student_phone', 'guardian_phone'], true) && is_string($value)) {
                $value = preg_replace('/[^0-9+]/', '', $value);
            }
            $changes[$key] = $value === '' ? null : $value;
        }
        ksort($changes, SORT_STRING);

        return $changes;
    }

    /** @param array<string, mixed> $input */
    private function assertInput(array $input, string $idempotencyKey): void
    {
        if (strlen($idempotencyKey) < 16 || strlen($idempotencyKey) > 180) {
            throw ValidationException::withMessages(['idempotency_key' => 'Idempotency keys must contain between 16 and 180 characters.']);
        }
        $allowedTopLevel = [
            'expected_student_version', 'guardian_id', 'expected_guardian_version',
            'expected_household_version', 'changes', 'reason', 'evidence_checksum',
        ];
        if (array_diff(array_keys($input), $allowedTopLevel) !== []) {
            throw ValidationException::withMessages(['request' => 'Unknown or server-owned profile correction input is not allowed.']);
        }
        if (! isset($input['expected_student_version']) || ! is_int($input['expected_student_version']) || $input['expected_student_version'] < 1) {
            throw ValidationException::withMessages(['expected_student_version' => 'A valid student profile version is required.']);
        }
        if (! isset($input['changes']) || ! is_array($input['changes']) || count($input['changes']) < 1 || count($input['changes']) > 10) {
            throw ValidationException::withMessages(['changes' => 'Between one and ten correctable fields are required.']);
        }
        $allowedChanges = [
            'given_name', 'middle_name', 'family_name', 'date_of_birth', 'gender',
            'student_email', 'student_phone', 'guardian_given_name',
            'guardian_family_name', 'guardian_email', 'guardian_phone',
            'household_name', 'primary_language',
        ];
        if (array_diff(array_keys($input['changes']), $allowedChanges) !== []) {
            throw ValidationException::withMessages(['changes' => 'One or more profile fields are not correctable.']);
        }
        $guardianFields = array_filter(array_keys($input['changes']), fn (string $key): bool => str_starts_with($key, 'guardian_'));
        if ($guardianFields !== [] && (! isset($input['guardian_id'], $input['expected_guardian_version']) || ! is_int($input['expected_guardian_version']) || $input['expected_guardian_version'] < 1)) {
            throw ValidationException::withMessages(['guardian_id' => 'Guardian changes require an explicit guardian and current version.']);
        }
        $householdFields = array_intersect(array_keys($input['changes']), ['household_name', 'primary_language']);
        if ($householdFields !== [] && (! isset($input['expected_household_version']) || ! is_int($input['expected_household_version']) || $input['expected_household_version'] < 1)) {
            throw ValidationException::withMessages(['expected_household_version' => 'Household changes require the current household version.']);
        }
        $reason = trim((string) ($input['reason'] ?? ''));
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages(['reason' => 'A correction reason between 10 and 500 characters is required.']);
        }
        if (preg_match('/^[a-f0-9]{64}$/', (string) ($input['evidence_checksum'] ?? '')) !== 1) {
            throw ValidationException::withMessages(['evidence_checksum' => 'A valid evidence checksum is required.']);
        }
        if (isset($input['changes']['date_of_birth'])) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $input['changes']['date_of_birth']);
            if ($date === false || $date->format('Y-m-d') !== $input['changes']['date_of_birth'] || $date >= new DateTimeImmutable('today')) {
                throw ValidationException::withMessages(['changes.date_of_birth' => 'A valid past date of birth is required.']);
            }
        }
        foreach (['student_email', 'guardian_email'] as $field) {
            $value = $input['changes'][$field] ?? null;
            if ($value !== null && filter_var(trim((string) $value), FILTER_VALIDATE_EMAIL) === false) {
                throw ValidationException::withMessages(["changes.{$field}" => 'A valid email address is required.']);
            }
        }
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    private function snapshot(Student $student, ?Guardian $guardian, ?Household $household, array $keys): array
    {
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

        return array_intersect_key($values, array_flip($keys));
    }

    /** @param array<string, mixed> $values */
    private function checksum(array $values): string
    {
        ksort($values, SORT_STRING);

        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    private function dateString(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return $value === null ? null : (string) $value;
    }
}
