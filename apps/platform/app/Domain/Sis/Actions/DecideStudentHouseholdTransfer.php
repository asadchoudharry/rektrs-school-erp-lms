<?php

namespace App\Domain\Sis\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Sis\Models\Guardian;
use App\Domain\Sis\Models\Household;
use App\Domain\Sis\Models\Student;
use App\Domain\Sis\Models\StudentHouseholdTransferRequest;
use App\Domain\Sis\Models\StudentLifecycleEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class DecideStudentHouseholdTransfer
{
    public function handle(User $actor, StudentHouseholdTransferRequest $request, string $decision, ?string $decisionReason): StudentHouseholdTransferRequest
    {
        Gate::forUser($actor)->authorize('sis.households.transfer.approve');
        if (! in_array($decision, ['approved', 'rejected'], true)) {
            throw ValidationException::withMessages(['decision' => 'The decision must be approved or rejected.']);
        }

        return DB::transaction(function () use ($actor, $decision, $decisionReason, $request): StudentHouseholdTransferRequest {
            $request = StudentHouseholdTransferRequest::query()->lockForUpdate()->findOrFail($request->getKey());
            if ($request->status !== 'pending') {
                throw ValidationException::withMessages(['request' => 'Only a pending household transfer may be decided.']);
            }
            if ($request->requested_by === $actor->getKey()) {
                throw ValidationException::withMessages(['actor' => 'Maker-checker requires a different household-transfer approver.']);
            }
            if ($decision === 'rejected') {
                $request->update([
                    'status' => 'rejected', 'decided_by' => $actor->getKey(), 'decided_at' => now(),
                    'decision_reason_ciphertext' => $decisionReason,
                ]);
                $this->audit($actor, $request, 'rejected');

                return $request->refresh();
            }

            $student = Student::query()->where('institution_id', $request->institution_id)->lockForUpdate()->findOrFail($request->student_id);
            if ($student->household_id !== $request->source_household_id || (int) $student->profile_version !== (int) $request->expected_student_version) {
                throw ValidationException::withMessages(['student' => 'The student or source household changed after this transfer was requested.']);
            }
            $householdIds = [$request->source_household_id, $request->target_household_id];
            sort($householdIds, SORT_STRING);
            $households = Household::query()
                ->where('institution_id', $request->institution_id)
                ->whereIn('id', $householdIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $source = $households->get($request->source_household_id);
            $target = $households->get($request->target_household_id);
            if ($source === null || $target === null
                || (int) $source->profile_version !== (int) $request->expected_source_household_version
                || (int) $target->profile_version !== (int) $request->expected_target_household_version) {
                throw ValidationException::withMessages(['household' => 'A household changed after this transfer was requested.']);
            }
            $guardian = Guardian::query()
                ->whereKey($request->target_primary_guardian_id)
                ->where('household_id', $target->getKey())
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();
            if ($guardian === null) {
                throw ValidationException::withMessages(['guardian' => 'The approved target guardian is no longer active in the target household.']);
            }

            DB::table('student_guardians')
                ->where('tenant_id', app(TenantContext::class)->tenantId())
                ->where('student_id', $student->getKey())
                ->where('is_primary', true)
                ->update(['is_primary' => false, 'updated_at' => now()]);
            DB::table('student_guardians')->upsert([[
                'id' => (string) Str::uuid7(),
                'tenant_id' => app(TenantContext::class)->tenantId(),
                'student_id' => $student->getKey(),
                'guardian_id' => $guardian->getKey(),
                'relationship' => $request->target_relationship,
                'is_primary' => true,
                'has_financial_responsibility' => $request->target_financial_responsibility,
                'can_pick_up' => $request->target_can_pick_up,
                'created_at' => now(),
                'updated_at' => now(),
            ]], ['tenant_id', 'student_id', 'guardian_id'], [
                'relationship', 'is_primary', 'has_financial_responsibility', 'can_pick_up', 'updated_at',
            ]);

            $student->update(['household_id' => $target->getKey(), 'profile_version' => $student->profile_version + 1]);
            $source->update(['profile_version' => $source->profile_version + 1]);
            $target->update(['profile_version' => $target->profile_version + 1]);
            StudentLifecycleEvent::query()->create([
                'student_id' => $student->getKey(),
                'event_type' => 'household_transferred',
                'reason' => 'Approved household transfer',
                'metadata' => [
                    'source_household_id' => $source->getKey(),
                    'target_household_id' => $target->getKey(),
                    'target_primary_guardian_id' => $guardian->getKey(),
                    'request_id' => $request->getKey(),
                ],
                'occurred_at' => now(),
                'created_at' => now(),
            ]);
            $request->update([
                'status' => 'approved', 'decided_by' => $actor->getKey(), 'decided_at' => now(),
                'decision_reason_ciphertext' => $decisionReason,
            ]);
            $this->audit($actor, $request, 'approved');

            return $request->refresh();
        }, attempts: 3);
    }

    private function audit(User $actor, StudentHouseholdTransferRequest $request, string $decision): void
    {
        AuditEvent::query()->create([
            'tenant_id' => app(TenantContext::class)->tenantId(),
            'actor_id' => $actor->getKey(),
            'action' => "sis.student.household_transfer.{$decision}",
            'aggregate_type' => 'sis_household_transfer_request',
            'aggregate_id' => $request->getKey(),
            'before' => ['household_id' => $request->source_household_id],
            'after' => ['household_id' => $request->target_household_id, 'status' => $decision],
            'metadata' => ['student_id' => $request->student_id, 'maker_checker_enforced' => true],
            'occurred_at' => now(),
        ]);
    }
}
