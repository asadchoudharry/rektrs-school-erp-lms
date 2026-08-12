<?php

namespace App\Domain\Sis\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Sis\Models\Student;
use App\Domain\Sis\Models\StudentDuplicateCase;
use App\Domain\Sis\Models\StudentIdentityAlias;
use App\Domain\Sis\Models\StudentLifecycleEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class DecideStudentDuplicateReview
{
    public function handle(User $actor, StudentDuplicateCase $case, string $decision, ?string $decisionReason): StudentDuplicateCase
    {
        Gate::forUser($actor)->authorize('sis.duplicates.approve');
        if (! in_array($decision, ['canonicalize', 'not_duplicate'], true)) {
            throw ValidationException::withMessages(['decision' => 'The decision must be canonicalize or not_duplicate.']);
        }

        return DB::transaction(function () use ($actor, $case, $decision, $decisionReason): StudentDuplicateCase {
            $case = StudentDuplicateCase::query()->lockForUpdate()->findOrFail($case->getKey());
            if ($case->status !== 'pending') {
                throw ValidationException::withMessages(['case' => 'Only a pending duplicate case may be decided.']);
            }
            if ($case->requested_by === $actor->getKey()) {
                throw ValidationException::withMessages(['actor' => 'Maker-checker requires a different duplicate-review approver.']);
            }
            if ($decision === 'not_duplicate') {
                $case->update([
                    'status' => 'not_duplicate', 'decided_by' => $actor->getKey(), 'decided_at' => now(),
                    'decision_reason_ciphertext' => $decisionReason,
                ]);
                $this->audit($actor, $case, 'not_duplicate');

                return $case->refresh();
            }

            $studentIds = [$case->canonical_student_id, $case->duplicate_student_id];
            sort($studentIds, SORT_STRING);
            $students = Student::query()
                ->where('institution_id', $case->institution_id)
                ->whereIn('id', $studentIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $canonical = $students->get($case->canonical_student_id);
            $duplicate = $students->get($case->duplicate_student_id);
            if ($canonical === null || $duplicate === null
                || (int) $canonical->profile_version !== (int) $case->expected_canonical_version
                || (int) $duplicate->profile_version !== (int) $case->expected_duplicate_version) {
                throw ValidationException::withMessages(['students' => 'A student changed after this duplicate review was requested.']);
            }
            $duplicateHasActiveEnrollment = $duplicate->enrollments()
                ->where('status', 'active')
                ->lockForUpdate()
                ->exists();
            if ($duplicateHasActiveEnrollment) {
                throw ValidationException::withMessages([
                    'duplicate_student_id' => 'Close or transfer the duplicate record active enrollment before canonicalization.',
                ]);
            }
            $existingAlias = StudentIdentityAlias::query()->where('alias_student_id', $duplicate->getKey())->lockForUpdate()->exists();
            if ($existingAlias) {
                throw ValidationException::withMessages(['duplicate_student_id' => 'The duplicate record already resolves to a canonical student.']);
            }

            StudentIdentityAlias::query()->create([
                'institution_id' => $case->institution_id,
                'canonical_student_id' => $canonical->getKey(),
                'alias_student_id' => $duplicate->getKey(),
                'duplicate_case_id' => $case->getKey(),
                'resolved_at' => now(),
            ]);
            $canonical->update(['profile_version' => $canonical->profile_version + 1]);
            $duplicate->update(['status' => 'inactive', 'profile_version' => $duplicate->profile_version + 1]);
            StudentLifecycleEvent::query()->create([
                'student_id' => $canonical->getKey(),
                'event_type' => 'duplicate_canonicalized',
                'reason' => 'Approved non-destructive duplicate reconciliation',
                'metadata' => ['alias_student_id' => $duplicate->getKey(), 'duplicate_case_id' => $case->getKey()],
                'occurred_at' => now(),
                'created_at' => now(),
            ]);
            StudentLifecycleEvent::query()->create([
                'student_id' => $duplicate->getKey(),
                'event_type' => 'canonicalized_as_alias',
                'reason' => 'Approved non-destructive duplicate reconciliation',
                'metadata' => ['canonical_student_id' => $canonical->getKey(), 'duplicate_case_id' => $case->getKey()],
                'occurred_at' => now(),
                'created_at' => now(),
            ]);
            $case->update([
                'status' => 'canonicalized', 'decided_by' => $actor->getKey(), 'decided_at' => now(),
                'decision_reason_ciphertext' => $decisionReason,
            ]);
            $this->audit($actor, $case, 'canonicalized');

            return $case->refresh();
        }, attempts: 3);
    }

    private function audit(User $actor, StudentDuplicateCase $case, string $decision): void
    {
        AuditEvent::query()->create([
            'tenant_id' => app(TenantContext::class)->tenantId(),
            'actor_id' => $actor->getKey(),
            'action' => "sis.student.duplicate_review.{$decision}",
            'aggregate_type' => 'sis_duplicate_student_case',
            'aggregate_id' => $case->getKey(),
            'before' => ['canonical_student_id' => $case->canonical_student_id, 'duplicate_student_id' => $case->duplicate_student_id],
            'after' => ['status' => $decision],
            'metadata' => ['non_destructive' => true, 'maker_checker_enforced' => true],
            'occurred_at' => now(),
        ]);
    }
}
