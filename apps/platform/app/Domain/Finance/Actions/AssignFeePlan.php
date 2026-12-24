<?php

namespace App\Domain\Finance\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Finance\Models\FamilyAccount;
use App\Domain\Finance\Models\FeeAssignment;
use App\Domain\Finance\Models\FeePlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class AssignFeePlan
{
    /**
     * @param  array<string, mixed>  $input
     * @return array{assignment:FeeAssignment,replayed:bool}
     */
    public function handle(User $actor, FeePlan $plan, FamilyAccount $account, array $input): array
    {
        Gate::forUser($actor)->authorize('finance.fee_assignments.manage');
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);

        if ($plan->status !== 'published') {
            throw ValidationException::withMessages(['fee_plan' => 'Only a published fee plan may be assigned.']);
        }
        if ($plan->currency !== $account->currency) {
            throw ValidationException::withMessages(['currency' => 'Fee plan and family account currencies must match.']);
        }

        return DB::transaction(function () use ($account, $actor, $context, $input, $institutionId, $plan): array {
            $assignmentKey = trim((string) $input['assignment_key']);
            $existing = FeeAssignment::query()
                ->where('assignment_key', $assignmentKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return ['assignment' => $existing, 'replayed' => true];
            }

            $assignment = FeeAssignment::query()->create([
                'institution_id' => $institutionId,
                'campus_id' => $context->campusId(),
                'academic_session_id' => $context->academicSessionId(),
                'fee_plan_id' => $plan->getKey(),
                'family_account_id' => $account->getKey(),
                'student_id' => $input['student_id'] ?? null,
                'assignment_key' => $assignmentKey,
                'billing_cycle' => $plan->billing_frequency,
                'assigned_on' => $input['assigned_on'],
                'starts_on' => $input['starts_on'],
                'ends_on' => $input['ends_on'] ?? null,
                'next_due_on' => $input['next_due_on'] ?? null,
                'status' => 'active',
                'evidence' => [
                    'fee_plan_version' => $plan->version,
                    'policy_reference' => $input['policy_reference'] ?? null,
                ],
                'assigned_by' => $actor->getKey(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'finance.fee_plan.assigned',
                'aggregate_type' => 'fee_assignment',
                'aggregate_id' => $assignment->getKey(),
                'after' => [
                    'fee_plan_id' => $plan->getKey(),
                    'family_account_id' => $account->getKey(),
                    'student_id' => $assignment->student_id,
                    'status' => $assignment->status,
                ],
                'metadata' => ['assignment_key_hash' => hash('sha256', $assignmentKey)],
                'occurred_at' => now(),
            ]);

            return ['assignment' => $assignment, 'replayed' => false];
        }, attempts: 3);
    }
}
