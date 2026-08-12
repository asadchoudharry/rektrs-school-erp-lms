<?php

namespace App\Domain\AcademicYear;

use App\Contracts\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class GovernedAcademicYearRollover
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function createPlan(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('academic_year.rollover.manage');

        return DB::transaction(function () use ($actor, $input): array {
            if ($input['source_academic_session_id'] === $input['target_academic_session_id']) {
                throw ValidationException::withMessages(['target_academic_session_id' => 'The rollover target must be a different academic session.']);
            }
            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['plan_key']);
            $existing = DB::table('tenant_academic_year_rollover_plans')
                ->where('tenant_id', $tenantId)->where('plan_key_hash', $keyHash)->lockForUpdate()->first();
            if ($existing) {
                if ($existing->source_scope_checksum !== $input['source_scope_checksum']
                    || $existing->target_structure_checksum !== $input['target_structure_checksum']) {
                    throw ValidationException::withMessages(['plan_key' => 'Rollover plan replay has conflicting source or target evidence.']);
                }

                return ['data' => $existing, 'replayed' => true];
            }
            $id = (string) Str::uuid7();
            DB::table('tenant_academic_year_rollover_plans')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'source_academic_session_id' => $input['source_academic_session_id'],
                'target_academic_session_id' => $input['target_academic_session_id'],
                'plan_key_hash' => $keyHash,
                'academic_year_code' => $input['academic_year_code'],
                'timezone' => $input['timezone'],
                'version' => $input['version'],
                'expected_student_count' => $input['expected_student_count'],
                'expected_section_count' => $input['expected_section_count'],
                'source_scope_checksum' => $input['source_scope_checksum'],
                'target_structure_checksum' => $input['target_structure_checksum'],
                'rollback_checkpoint_checksum' => $input['rollback_checkpoint_checksum'],
                'requested_by_hash' => $this->actorHash($actor),
                'status' => 'draft',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'academic_year.rollover.plan.created', 'academic_year_rollover_plan', $id, $input['source_scope_checksum']);

            return ['data' => DB::table('tenant_academic_year_rollover_plans')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function recordReadiness(User $actor, string $planId, array $input): array
    {
        Gate::forUser($actor)->authorize('academic_year.rollover.assess');

        return DB::transaction(function () use ($actor, $planId, $input): array {
            $plan = DB::table('tenant_academic_year_rollover_plans')->where('id', $planId)->lockForUpdate()->firstOrFail();
            if (! in_array($plan->status, ['draft', 'blocked', 'ready'], true)) {
                throw ValidationException::withMessages(['plan' => 'Readiness can only be assessed before decisions are staged.']);
            }
            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['snapshot_key']);
            $existing = DB::table('tenant_academic_year_rollover_readiness')
                ->where('tenant_id', $tenantId)->where('snapshot_key_hash', $keyHash)->lockForUpdate()->first();
            if ($existing) {
                if ($existing->report_checksum !== $input['report_checksum']) {
                    throw ValidationException::withMessages(['snapshot_key' => 'Readiness replay has conflicting evidence.']);
                }

                return ['data' => $existing, 'replayed' => true];
            }
            $ready = $input['expected_result_lock_count'] === $input['observed_result_lock_count']
                && $input['open_finance_item_count'] === 0
                && $input['unresolved_attendance_item_count'] === 0
                && $input['structure_mapping_blocker_count'] === 0
                && $input['control_count'] === $input['passed_control_count'];
            $id = (string) Str::uuid7();
            DB::table('tenant_academic_year_rollover_readiness')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'plan_id' => $planId,
                'snapshot_key_hash' => $keyHash,
                'expected_result_lock_count' => $input['expected_result_lock_count'],
                'observed_result_lock_count' => $input['observed_result_lock_count'],
                'open_finance_item_count' => $input['open_finance_item_count'],
                'unresolved_attendance_item_count' => $input['unresolved_attendance_item_count'],
                'structure_mapping_blocker_count' => $input['structure_mapping_blocker_count'],
                'control_count' => $input['control_count'],
                'passed_control_count' => $input['passed_control_count'],
                'result_control_checksum' => $input['result_control_checksum'],
                'finance_control_checksum' => $input['finance_control_checksum'],
                'operations_control_checksum' => $input['operations_control_checksum'],
                'report_checksum' => $input['report_checksum'],
                'status' => $ready ? 'ready' : 'blocked',
                'assessed_by_hash' => $this->actorHash($actor),
                'assessed_at' => $input['assessed_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tenant_academic_year_rollover_plans')->where('id', $planId)->update([
                'status' => $ready ? 'ready' : 'blocked',
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'academic_year.rollover.readiness.recorded', 'academic_year_rollover_plan', $planId, $input['report_checksum']);

            return ['data' => DB::table('tenant_academic_year_rollover_readiness')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function recordDecision(User $actor, string $planId, array $input): array
    {
        Gate::forUser($actor)->authorize('academic_year.rollover.manage');

        return DB::transaction(function () use ($actor, $planId, $input): array {
            $plan = DB::table('tenant_academic_year_rollover_plans')->where('id', $planId)->lockForUpdate()->firstOrFail();
            if (! in_array($plan->status, ['ready', 'decisions_staged'], true)) {
                throw ValidationException::withMessages(['plan' => 'Student decisions require a passed readiness snapshot.']);
            }
            if (in_array($input['decision'], ['promote', 'retain', 'transfer'], true) && empty($input['target_section_reference_hash'])) {
                throw ValidationException::withMessages(['target_section_reference_hash' => 'This decision requires a target section reference.']);
            }
            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['decision_key']);
            $existing = DB::table('tenant_academic_year_rollover_decisions')
                ->where('tenant_id', $tenantId)->where('decision_key_hash', $keyHash)->lockForUpdate()->first();
            if ($existing) {
                if ($existing->evidence_checksum !== $input['evidence_checksum']) {
                    throw ValidationException::withMessages(['decision_key' => 'Decision replay has conflicting evidence.']);
                }

                return ['data' => $existing, 'replayed' => true];
            }
            $id = (string) Str::uuid7();
            DB::table('tenant_academic_year_rollover_decisions')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'plan_id' => $planId,
                'decision_key_hash' => $keyHash,
                'student_reference_hash' => $input['student_reference_hash'],
                'source_section_reference_hash' => $input['source_section_reference_hash'],
                'target_section_reference_hash' => $input['target_section_reference_hash'] ?? null,
                'decision' => $input['decision'],
                'fee_carry_forward_minor' => $input['fee_carry_forward_minor'],
                'sequence' => $input['sequence'],
                'evidence_checksum' => $input['evidence_checksum'],
                'recorded_by_hash' => $this->actorHash($actor),
                'recorded_at' => $input['recorded_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tenant_academic_year_rollover_plans')->where('id', $planId)->update(['status' => 'decisions_staged', 'updated_at' => now()]);
            $this->receipt($actor, 'academic_year.rollover.decision.recorded', 'academic_year_rollover_plan', $planId, $input['evidence_checksum']);

            return ['data' => DB::table('tenant_academic_year_rollover_decisions')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function approve(User $actor, string $planId, array $input): object
    {
        Gate::forUser($actor)->authorize('academic_year.rollover.approve');

        return DB::transaction(function () use ($actor, $planId, $input): object {
            $plan = DB::table('tenant_academic_year_rollover_plans')->where('id', $planId)->lockForUpdate()->firstOrFail();
            $actorHash = $this->actorHash($actor);
            $decisionCount = DB::table('tenant_academic_year_rollover_decisions')->where('plan_id', $planId)->count();
            $readiness = DB::table('tenant_academic_year_rollover_readiness')->where('plan_id', $planId)->where('status', 'ready')->latest('assessed_at')->first();
            if ($plan->status !== 'decisions_staged'
                || $decisionCount !== (int) $plan->expected_student_count
                || ! $readiness
                || hash_equals($plan->requested_by_hash, $actorHash)) {
                throw ValidationException::withMessages(['plan' => 'Approval requires complete decisions, passed readiness and a different authorized actor.']);
            }
            DB::table('tenant_academic_year_rollover_approvals')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $this->tenantContext->tenantId(),
                'plan_id' => $planId,
                'decision_set_checksum' => $input['decision_set_checksum'],
                'readiness_report_checksum' => $readiness->report_checksum,
                'requested_by_hash' => $plan->requested_by_hash,
                'approved_by_hash' => $actorHash,
                'approval_evidence_checksum' => $input['approval_evidence_checksum'],
                'approved_at' => $input['approved_at'],
                'created_at' => now(),
            ]);
            DB::table('tenant_academic_year_rollover_plans')->where('id', $planId)->update([
                'approved_by_hash' => $actorHash,
                'status' => 'approved',
                'approved_at' => $input['approved_at'],
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'academic_year.rollover.approved', 'academic_year_rollover_plan', $planId, $input['approval_evidence_checksum']);

            return DB::table('tenant_academic_year_rollover_plans')->where('id', $planId)->first();
        }, attempts: 3);
    }

    public function recordChunk(User $actor, string $planId, array $input): array
    {
        Gate::forUser($actor)->authorize('academic_year.rollover.execute');

        return DB::transaction(function () use ($actor, $planId, $input): array {
            $plan = DB::table('tenant_academic_year_rollover_plans')->where('id', $planId)->lockForUpdate()->firstOrFail();
            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['chunk_key']);
            $existing = DB::table('tenant_academic_year_rollover_chunks')
                ->where('tenant_id', $tenantId)->where('chunk_key_hash', $keyHash)->lockForUpdate()->first();
            if ($existing) {
                if ($existing->chunk_receipt_checksum !== $input['chunk_receipt_checksum']) {
                    throw ValidationException::withMessages(['chunk_key' => 'Chunk replay has conflicting execution evidence.']);
                }

                return ['data' => $existing, 'replayed' => true];
            }
            $expectedSequence = ((int) DB::table('tenant_academic_year_rollover_chunks')->where('plan_id', $planId)->max('sequence')) + 1;
            $classified = $input['promoted_count'] + $input['retained_count'] + $input['graduated_count'] + $input['closed_count'];
            if (! in_array($plan->status, ['approved', 'executing'], true)
                || $input['sequence'] !== $expectedSequence
                || $input['source_row_count'] !== $input['target_row_count']
                || $classified !== $input['target_row_count']
                || $input['ledger_debit_minor'] !== $input['ledger_credit_minor']) {
                throw ValidationException::withMessages(['chunk' => 'Execution requires approval, monotonic sequence, exact row classification and a balanced carry-forward ledger.']);
            }
            $id = (string) Str::uuid7();
            DB::table('tenant_academic_year_rollover_chunks')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'plan_id' => $planId,
                'chunk_key_hash' => $keyHash,
                'sequence' => $input['sequence'],
                'source_row_count' => $input['source_row_count'],
                'target_row_count' => $input['target_row_count'],
                'promoted_count' => $input['promoted_count'],
                'retained_count' => $input['retained_count'],
                'graduated_count' => $input['graduated_count'],
                'closed_count' => $input['closed_count'],
                'ledger_debit_minor' => $input['ledger_debit_minor'],
                'ledger_credit_minor' => $input['ledger_credit_minor'],
                'source_checksum' => $input['source_checksum'],
                'target_checksum' => $input['target_checksum'],
                'prior_checkpoint_checksum' => $input['prior_checkpoint_checksum'],
                'chunk_receipt_checksum' => $input['chunk_receipt_checksum'],
                'status' => 'committed',
                'executed_by_hash' => $this->actorHash($actor),
                'executed_at' => $input['executed_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tenant_academic_year_rollover_plans')->where('id', $planId)->update(['status' => 'executing', 'updated_at' => now()]);
            $this->receipt($actor, 'academic_year.rollover.chunk.committed', 'academic_year_rollover_plan', $planId, $input['chunk_receipt_checksum']);

            return ['data' => DB::table('tenant_academic_year_rollover_chunks')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function reconcile(User $actor, string $planId, array $input): array
    {
        Gate::forUser($actor)->authorize('academic_year.rollover.reconcile');

        return DB::transaction(function () use ($actor, $planId, $input): array {
            $plan = DB::table('tenant_academic_year_rollover_plans')->where('id', $planId)->lockForUpdate()->firstOrFail();
            if ($plan->status !== 'executing') {
                throw ValidationException::withMessages(['plan' => 'Only an executed rollover can be reconciled.']);
            }
            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['run_key']);
            $existing = DB::table('tenant_academic_year_rollover_reconciliations')
                ->where('tenant_id', $tenantId)->where('run_key_hash', $keyHash)->lockForUpdate()->first();
            if ($existing) {
                if ($existing->report_checksum !== $input['report_checksum']) {
                    throw ValidationException::withMessages(['run_key' => 'Reconciliation replay has conflicting evidence.']);
                }

                return ['data' => $existing, 'replayed' => true];
            }
            $decisionCount = DB::table('tenant_academic_year_rollover_decisions')->where('plan_id', $planId)->count();
            $sourceRows = (int) DB::table('tenant_academic_year_rollover_chunks')->where('plan_id', $planId)->sum('source_row_count');
            $targetRows = (int) DB::table('tenant_academic_year_rollover_chunks')->where('plan_id', $planId)->sum('target_row_count');
            $debit = (int) DB::table('tenant_academic_year_rollover_chunks')->where('plan_id', $planId)->sum('ledger_debit_minor');
            $credit = (int) DB::table('tenant_academic_year_rollover_chunks')->where('plan_id', $planId)->sum('ledger_credit_minor');
            $passed = $decisionCount === $input['decision_count']
                && $sourceRows === $input['source_row_count']
                && $targetRows === $input['target_row_count']
                && $sourceRows === $targetRows
                && $debit === $input['ledger_debit_minor']
                && $credit === $input['ledger_credit_minor']
                && $debit === $credit
                && $input['control_count'] === $input['passed_control_count']
                && $input['blocking_item_count'] === 0;
            $id = (string) Str::uuid7();
            DB::table('tenant_academic_year_rollover_reconciliations')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'plan_id' => $planId,
                'run_key_hash' => $keyHash,
                'decision_count' => $input['decision_count'],
                'source_row_count' => $input['source_row_count'],
                'target_row_count' => $input['target_row_count'],
                'ledger_debit_minor' => $input['ledger_debit_minor'],
                'ledger_credit_minor' => $input['ledger_credit_minor'],
                'control_count' => $input['control_count'],
                'passed_control_count' => $input['passed_control_count'],
                'blocking_item_count' => $input['blocking_item_count'],
                'student_control_checksum' => $input['student_control_checksum'],
                'finance_control_checksum' => $input['finance_control_checksum'],
                'operations_control_checksum' => $input['operations_control_checksum'],
                'report_checksum' => $input['report_checksum'],
                'status' => $passed ? 'passed' : 'blocked',
                'reconciled_by_hash' => $this->actorHash($actor),
                'reconciled_at' => $input['reconciled_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tenant_academic_year_rollover_plans')->where('id', $planId)->update([
                'status' => $passed ? 'reconciled' : 'reconciliation_blocked',
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'academic_year.rollover.reconciled', 'academic_year_rollover_plan', $planId, $input['report_checksum']);

            return ['data' => DB::table('tenant_academic_year_rollover_reconciliations')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function complete(User $actor, string $planId, array $input): object
    {
        Gate::forUser($actor)->authorize('academic_year.rollover.approve');

        return DB::transaction(function () use ($actor, $planId, $input): object {
            $plan = DB::table('tenant_academic_year_rollover_plans')->where('id', $planId)->lockForUpdate()->firstOrFail();
            $reconciliation = DB::table('tenant_academic_year_rollover_reconciliations')
                ->where('plan_id', $planId)->where('status', 'passed')->latest('reconciled_at')->first();
            if ($plan->status !== 'reconciled' || ! $reconciliation || ! hash_equals($reconciliation->report_checksum, $input['reconciliation_report_checksum'])) {
                throw ValidationException::withMessages(['plan' => 'Final close requires the exact passed reconciliation report.']);
            }
            DB::table('tenant_academic_year_rollover_plans')->where('id', $planId)->update([
                'status' => 'completed',
                'completed_at' => $input['completed_at'],
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'academic_year.rollover.completed', 'academic_year_rollover_plan', $planId, $input['completion_evidence_checksum']);

            return DB::table('tenant_academic_year_rollover_plans')->where('id', $planId)->first();
        }, attempts: 3);
    }

    public function rollback(User $actor, string $planId, array $input): object
    {
        Gate::forUser($actor)->authorize('academic_year.rollover.rollback');

        return DB::transaction(function () use ($actor, $planId, $input): object {
            $plan = DB::table('tenant_academic_year_rollover_plans')->where('id', $planId)->lockForUpdate()->firstOrFail();
            if (! in_array($plan->status, ['reconciled', 'completed'], true)
                || ! hash_equals($plan->rollback_checkpoint_checksum, $input['checkpoint_checksum'])
                || $input['expected_restore_count'] !== $input['observed_restore_count']
                || hash_equals($input['requested_by_hash'], $input['verified_by_hash'])) {
                throw ValidationException::withMessages(['rollback' => 'Rollback requires the original checkpoint, exact restored count and a different verifier.']);
            }
            $id = (string) Str::uuid7();
            DB::table('tenant_academic_year_rollover_rollbacks')->insert([
                'id' => $id,
                'tenant_id' => $this->tenantContext->tenantId(),
                'plan_id' => $planId,
                'rollback_key_hash' => $this->hash($input['rollback_key']),
                'checkpoint_checksum' => $input['checkpoint_checksum'],
                'expected_restore_count' => $input['expected_restore_count'],
                'observed_restore_count' => $input['observed_restore_count'],
                'restore_checksum' => $input['restore_checksum'],
                'requested_by_hash' => $input['requested_by_hash'],
                'verified_by_hash' => $input['verified_by_hash'],
                'evidence_checksum' => $input['evidence_checksum'],
                'status' => 'verified',
                'rolled_back_at' => $input['rolled_back_at'],
                'created_at' => now(),
            ]);
            DB::table('tenant_academic_year_rollover_plans')->where('id', $planId)->update(['status' => 'rolled_back', 'updated_at' => now()]);
            $this->receipt($actor, 'academic_year.rollover.rolled_back', 'academic_year_rollover_plan', $planId, $input['evidence_checksum']);

            return DB::table('tenant_academic_year_rollover_rollbacks')->where('id', $id)->first();
        }, attempts: 3);
    }

    private function actorHash(User $actor): string
    {
        return hash('sha256', implode('|', [
            $this->tenantContext->tenantId(),
            (string) $actor->getKey(),
            (string) $actor->email_verified_at?->getTimestamp(),
        ]));
    }

    private function hash(string $value): string
    {
        return hash('sha256', $this->tenantContext->tenantId().'|'.$value);
    }

    private function receipt(User $actor, string $eventType, string $aggregateType, string $aggregateId, string $evidenceChecksum): void
    {
        DB::table('tenant_academic_year_rollover_audit_receipts')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $this->tenantContext->tenantId(),
            'event_type' => $eventType,
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'actor_hash' => $this->actorHash($actor),
            'evidence_checksum' => $evidenceChecksum,
            'occurred_at' => now(),
            'created_at' => now(),
        ]);
    }
}
