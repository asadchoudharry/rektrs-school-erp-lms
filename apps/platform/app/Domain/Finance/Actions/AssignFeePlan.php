<?php

namespace App\Domain\Finance\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Finance\Models\FamilyAccount;
use App\Domain\Finance\Models\FeeAssignment;
use App\Domain\Finance\Models\FeePlan;
use App\Domain\Finance\Support\FeeAssignmentIdentityLock;
use App\Domain\Sis\Models\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use JsonException;

final class AssignFeePlan
{
    /**
     * @param  array<array-key, mixed>  $input
     * @return array{assignment:FeeAssignment,replayed:bool}
     */
    public function handle(User $actor, FeePlan $plan, FamilyAccount $account, array $input): array
    {
        Gate::forUser($actor)->authorize('finance.fee_assignments.manage');

        $context = app(TenantContext::class);
        $tenantId = $context->tenantId();
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);
        $academicSessionId = $context->academicSessionId()
            ?? throw ValidationException::withMessages(['context' => 'Academic session context is required.']);
        $assignmentKey = trim((string) ($input['assignment_key'] ?? ''));

        if (strlen($assignmentKey) < 16 || strlen($assignmentKey) > 160) {
            throw ValidationException::withMessages([
                'assignment_key' => 'Assignment keys must contain between 16 and 160 characters.',
            ]);
        }

        $assignmentKeyHash = hash('sha256', $assignmentKey);
        $requestFingerprint = $this->requestFingerprint(
            actor: $actor,
            context: $context,
            plan: $plan,
            account: $account,
            input: $input,
            assignmentKeyHash: $assignmentKeyHash,
        );

        return DB::transaction(function () use (
            $account,
            $actor,
            $assignmentKey,
            $assignmentKeyHash,
            $context,
            $institutionId,
            $academicSessionId,
            $input,
            $plan,
            $requestFingerprint,
            $tenantId,
        ): array {
            // Serialize the absent-row case before reading or creating the assignment.
            app(FeeAssignmentIdentityLock::class)
                ->lockHashes($tenantId, [$assignmentKeyHash]);

            $existing = FeeAssignment::query()
                ->where('assignment_key', $assignmentKey)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                $evidence = $existing->getAttribute('evidence');
                $recordedFingerprint = is_array($evidence)
                    ? ($evidence['request_fingerprint'] ?? null)
                    : null;
                $fingerprintVersion = is_array($evidence)
                    ? ($evidence['request_fingerprint_version'] ?? 1)
                    : null;
                $expectedFingerprint = match ($fingerprintVersion) {
                    1 => $this->legacyRequestFingerprint(
                        actor: $actor,
                        context: $context,
                        plan: $plan,
                        account: $account,
                        input: $input,
                        assignmentKeyHash: $assignmentKeyHash,
                    ),
                    2 => $requestFingerprint,
                    default => null,
                };

                if (
                    ! is_string($recordedFingerprint)
                    || ! is_string($expectedFingerprint)
                    || ! hash_equals($recordedFingerprint, $expectedFingerprint)
                    || ! $this->matchesAuditEvidence(
                        assignment: $existing,
                        tenantId: $tenantId,
                        assignmentKeyHash: $assignmentKeyHash,
                        fingerprintVersion: $fingerprintVersion,
                        requestFingerprint: $recordedFingerprint,
                    )
                    || (string) $existing->assigned_by !== (string) $actor->getKey()
                ) {
                    throw ValidationException::withMessages([
                        'assignment_key' => 'Fee assignment replay does not match the original actor or request.',
                    ]);
                }

                return ['assignment' => $existing, 'replayed' => true];
            }

            // Keep the family-account-first lock order used by invoice/payment writes.
            $lockedAccount = FamilyAccount::query()
                ->whereKey($account->getKey())
                ->lockForUpdate()
                ->first();
            $lockedPlan = FeePlan::query()
                ->whereKey($plan->getKey())
                ->lockForUpdate()
                ->first();

            if (
                $lockedAccount === null
                || (string) $lockedAccount->institution_id !== $institutionId
            ) {
                throw ValidationException::withMessages([
                    'family_account_id' => 'Family account is unavailable in the active institution.',
                ]);
            }

            if (
                $lockedPlan === null
                || (string) $lockedPlan->institution_id !== $institutionId
                || (string) $lockedPlan->academic_session_id !== $academicSessionId
                || (
                    $lockedPlan->campus_id !== null
                    && (string) $lockedPlan->campus_id !== (string) $context->campusId()
                )
            ) {
                throw ValidationException::withMessages([
                    'fee_plan' => 'Fee plan is unavailable in the active institution, campus and academic session.',
                ]);
            }

            if ($lockedPlan->status !== 'published') {
                throw ValidationException::withMessages([
                    'fee_plan' => 'Only a published fee plan may be assigned.',
                ]);
            }

            if ($lockedAccount->status !== 'active') {
                throw ValidationException::withMessages([
                    'family_account_id' => 'Only an active family account may receive a fee plan.',
                ]);
            }

            if ($lockedPlan->currency !== $lockedAccount->currency) {
                throw ValidationException::withMessages([
                    'currency' => 'Fee plan and family account currencies must match.',
                ]);
            }

            $studentId = isset($input['student_id']) && $input['student_id'] !== ''
                ? (string) $input['student_id']
                : null;

            if ($studentId !== null) {
                if ($lockedAccount->household_id === null) {
                    throw ValidationException::withMessages([
                        'student_id' => 'A student-specific fee assignment requires a linked family household.',
                    ]);
                }

                $student = Student::query()
                    ->whereKey($studentId)
                    ->where('institution_id', $institutionId)
                    ->where('household_id', $lockedAccount->household_id)
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->first(['id']);

                if ($student === null) {
                    throw ValidationException::withMessages([
                        'student_id' => 'Student must belong to the selected family account in the active institution.',
                    ]);
                }
            }

            $lockedFingerprint = $this->requestFingerprint(
                actor: $actor,
                context: $context,
                plan: $lockedPlan,
                account: $lockedAccount,
                input: $input,
                assignmentKeyHash: $assignmentKeyHash,
            );

            if (! hash_equals($requestFingerprint, $lockedFingerprint)) {
                throw ValidationException::withMessages([
                    'references' => 'Fee plan or family account changed while the assignment was being processed. Refresh and retry.',
                ]);
            }

            $policyReference = isset($input['policy_reference'])
                ? trim((string) $input['policy_reference'])
                : null;
            $policyReference = $policyReference === '' ? null : $policyReference;

            $assignment = FeeAssignment::query()->create([
                'institution_id' => $institutionId,
                'campus_id' => $context->campusId(),
                'academic_session_id' => $academicSessionId,
                'fee_plan_id' => $lockedPlan->getKey(),
                'family_account_id' => $lockedAccount->getKey(),
                'student_id' => $studentId,
                'assignment_key' => $assignmentKey,
                'billing_cycle' => $lockedPlan->billing_frequency,
                'assigned_on' => CarbonImmutable::parse((string) $input['assigned_on'])->toDateString(),
                'starts_on' => CarbonImmutable::parse((string) $input['starts_on'])->toDateString(),
                'ends_on' => isset($input['ends_on'])
                    ? CarbonImmutable::parse((string) $input['ends_on'])->toDateString()
                    : null,
                'next_due_on' => isset($input['next_due_on'])
                    ? CarbonImmutable::parse((string) $input['next_due_on'])->toDateString()
                    : null,
                'status' => 'active',
                'evidence' => [
                    'fee_plan_version' => (int) $lockedPlan->version,
                    'policy_reference' => $policyReference,
                    'assignment_key_hash' => $assignmentKeyHash,
                    'request_fingerprint_version' => 2,
                    'request_fingerprint' => $lockedFingerprint,
                ],
                'assigned_by' => $actor->getKey(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'finance.fee_plan.assigned',
                'aggregate_type' => 'fee_assignment',
                'aggregate_id' => $assignment->getKey(),
                'after' => [
                    'fee_plan_id' => $lockedPlan->getKey(),
                    'fee_plan_version' => (int) $lockedPlan->version,
                    'family_account_id' => $lockedAccount->getKey(),
                    'student_id' => $assignment->student_id,
                    'status' => $assignment->status,
                ],
                'metadata' => [
                    'assignment_key_hash' => $assignmentKeyHash,
                    'request_fingerprint_version' => 2,
                    'request_fingerprint' => $lockedFingerprint,
                ],
                'occurred_at' => now(),
            ]);

            return ['assignment' => $assignment, 'replayed' => false];
        }, attempts: 5);
    }

    private function matchesAuditEvidence(
        FeeAssignment $assignment,
        string $tenantId,
        string $assignmentKeyHash,
        mixed $fingerprintVersion,
        string $requestFingerprint,
    ): bool {
        $event = DB::table('audit_events')
            ->where('tenant_id', $tenantId)
            ->where('action', 'finance.fee_plan.assigned')
            ->where('aggregate_type', 'fee_assignment')
            ->where('aggregate_id', $assignment->getKey())
            ->orderByDesc('occurred_at')
            ->first();

        if (! is_string($event?->metadata)) {
            return false;
        }

        try {
            $metadata = json_decode($event->metadata, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return false;
        }

        if (! is_array($metadata)) {
            return false;
        }

        // Version 1 audit rows predate the explicit version field.
        $auditVersion = $metadata['request_fingerprint_version'] ?? 1;

        return $auditVersion === $fingerprintVersion
            && is_string($metadata['assignment_key_hash'] ?? null)
            && hash_equals($metadata['assignment_key_hash'], $assignmentKeyHash)
            && is_string($metadata['request_fingerprint'] ?? null)
            && hash_equals($metadata['request_fingerprint'], $requestFingerprint);
    }

    /**
     * Hash the caller's stable intent, not mutable plan/account attributes.
     * A retry with the same key and payload must return the original result
     * even if the referenced plan or account changed after the first commit.
     *
     * @param  array<array-key, mixed>  $input
     */
    private function requestFingerprint(
        User $actor,
        TenantContext $context,
        FeePlan $plan,
        FamilyAccount $account,
        array $input,
        string $assignmentKeyHash,
    ): string {
        return hash('sha256', json_encode($this->canonicalize([
            'tenant_id' => $context->tenantId(),
            'institution_id' => $context->institutionId(),
            'campus_id' => $context->campusId(),
            'academic_session_id' => $context->academicSessionId(),
            'actor_id' => (string) $actor->getKey(),
            'assignment_key_hash' => $assignmentKeyHash,
            'fee_plan_id' => (string) $plan->getKey(),
            'family_account_id' => (string) $account->getKey(),
            'student_id' => isset($input['student_id']) && $input['student_id'] !== ''
                ? (string) $input['student_id']
                : null,
            'assigned_on' => CarbonImmutable::parse((string) $input['assigned_on'])->toDateString(),
            'starts_on' => CarbonImmutable::parse((string) $input['starts_on'])->toDateString(),
            'ends_on' => isset($input['ends_on'])
                ? CarbonImmutable::parse((string) $input['ends_on'])->toDateString()
                : null,
            'next_due_on' => isset($input['next_due_on'])
                ? CarbonImmutable::parse((string) $input['next_due_on'])->toDateString()
                : null,
            'policy_reference' => isset($input['policy_reference'])
                && trim((string) $input['policy_reference']) !== ''
                    ? trim((string) $input['policy_reference'])
                    : null,
        ]), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /** @param  array<array-key, mixed>  $input */
    private function legacyRequestFingerprint(
        User $actor,
        TenantContext $context,
        FeePlan $plan,
        FamilyAccount $account,
        array $input,
        string $assignmentKeyHash,
    ): string {
        return hash('sha256', json_encode($this->canonicalize([
            'tenant_id' => $context->tenantId(),
            'institution_id' => $context->institutionId(),
            'campus_id' => $context->campusId(),
            'academic_session_id' => $context->academicSessionId(),
            'actor_id' => (string) $actor->getKey(),
            'assignment_key_hash' => $assignmentKeyHash,
            'fee_plan_id' => (string) $plan->getKey(),
            'fee_plan_version' => (int) $plan->version,
            'fee_plan_institution_id' => (string) $plan->institution_id,
            'fee_plan_campus_id' => $plan->campus_id === null ? null : (string) $plan->campus_id,
            'fee_plan_session_id' => (string) $plan->academic_session_id,
            'fee_plan_academic_class_id' => $plan->academic_class_id === null ? null : (string) $plan->academic_class_id,
            'fee_plan_currency' => (string) $plan->currency,
            'billing_cycle' => (string) $plan->billing_frequency,
            'family_account_id' => (string) $account->getKey(),
            'family_account_institution_id' => (string) $account->institution_id,
            'family_account_household_id' => $account->household_id === null ? null : (string) $account->household_id,
            'family_account_currency' => (string) $account->currency,
            'student_id' => isset($input['student_id']) && $input['student_id'] !== ''
                ? (string) $input['student_id']
                : null,
            'assigned_on' => CarbonImmutable::parse((string) $input['assigned_on'])->toDateString(),
            'starts_on' => CarbonImmutable::parse((string) $input['starts_on'])->toDateString(),
            'ends_on' => isset($input['ends_on'])
                ? CarbonImmutable::parse((string) $input['ends_on'])->toDateString()
                : null,
            'next_due_on' => isset($input['next_due_on'])
                ? CarbonImmutable::parse((string) $input['next_due_on'])->toDateString()
                : null,
            'policy_reference' => isset($input['policy_reference'])
                && trim((string) $input['policy_reference']) !== ''
                    ? trim((string) $input['policy_reference'])
                    : null,
        ]), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->canonicalize($item), $value);
        }

        ksort($value, SORT_STRING);

        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalize($item);
        }

        return $value;
    }
}
