<?php

namespace App\Domain\DataQuality;

use App\Contracts\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class GovernedDataQualityOperations
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function catalog(User $actor, array $filters): object
    {
        Gate::forUser($actor)->authorize('platform.data_quality.read');

        $query = DB::table('tenant_data_quality_runs')
            ->join('tenant_data_quality_contracts', 'tenant_data_quality_contracts.id', '=', 'tenant_data_quality_runs.contract_id')
            ->where('tenant_data_quality_runs.tenant_id', $this->tenantContext->tenantId())
            ->select([
                'tenant_data_quality_runs.*',
                'tenant_data_quality_contracts.domain_code',
                'tenant_data_quality_contracts.dataset_code',
                'tenant_data_quality_contracts.version as contract_version',
            ])
            ->orderByDesc('tenant_data_quality_runs.started_at');

        foreach (['domain_code', 'dataset_code'] as $filter) {
            if (! empty($filters[$filter])) {
                $query->where("tenant_data_quality_contracts.{$filter}", $filters[$filter]);
            }
        }
        if (! empty($filters['status'])) {
            $query->where('tenant_data_quality_runs.status', $filters['status']);
        }

        return $query->paginate((int) ($filters['per_page'] ?? 25));
    }

    public function createContract(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.data_quality.manage');

        return DB::transaction(function () use ($actor, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['contract_key']);
            $existing = DB::table('tenant_data_quality_contracts')
                ->where('tenant_id', $tenantId)
                ->where('contract_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if (! hash_equals($existing->schema_checksum, $input['schema_checksum'])
                    || ! hash_equals($existing->mapping_checksum, $input['mapping_checksum'])) {
                    throw ValidationException::withMessages([
                        'contract_key' => 'Data-contract replay has conflicting schema or mapping evidence.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $latestVersion = (int) DB::table('tenant_data_quality_contracts')
                ->where('tenant_id', $tenantId)
                ->where('domain_code', $input['domain_code'])
                ->where('dataset_code', $input['dataset_code'])
                ->max('version');
            if ($input['version'] !== $latestVersion + 1) {
                throw ValidationException::withMessages([
                    'version' => 'Data-contract versions must advance monotonically without gaps.',
                ]);
            }

            $id = (string) Str::uuid7();
            DB::table('tenant_data_quality_contracts')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'contract_key_hash' => $keyHash,
                'domain_code' => $input['domain_code'],
                'dataset_code' => $input['dataset_code'],
                'version' => $input['version'],
                'schema_checksum' => $input['schema_checksum'],
                'mapping_checksum' => $input['mapping_checksum'],
                'requested_by_hash' => $this->actorHash($actor),
                'status' => 'pending_approval',
                'effective_from' => $input['effective_from'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'data_quality.contract.staged', 'data_quality_contract', $id, $input['schema_checksum']);

            return ['data' => DB::table('tenant_data_quality_contracts')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function approveContract(User $actor, string $contractId, array $input): object
    {
        Gate::forUser($actor)->authorize('platform.data_quality.approve');

        return DB::transaction(function () use ($actor, $contractId, $input): object {
            $contract = DB::table('tenant_data_quality_contracts')->where('id', $contractId)->lockForUpdate()->firstOrFail();
            $actorHash = $this->actorHash($actor);
            if ($contract->status !== 'pending_approval'
                || hash_equals($contract->requested_by_hash, $actorHash)
                || ! hash_equals($contract->schema_checksum, $input['schema_checksum'])
                || ! hash_equals($contract->mapping_checksum, $input['mapping_checksum'])) {
                throw ValidationException::withMessages([
                    'contract' => 'Data-contract approval requires exact checksums and a different authorized actor.',
                ]);
            }

            DB::table('tenant_data_quality_contracts')
                ->where('tenant_id', $this->tenantContext->tenantId())
                ->where('domain_code', $contract->domain_code)
                ->where('dataset_code', $contract->dataset_code)
                ->where('status', 'published')
                ->update(['status' => 'superseded', 'updated_at' => now()]);
            DB::table('tenant_data_quality_contracts')->where('id', $contractId)->update([
                'approved_by_hash' => $actorHash,
                'status' => 'published',
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'data_quality.contract.published', 'data_quality_contract', $contractId, $input['approval_evidence_checksum']);

            return DB::table('tenant_data_quality_contracts')->where('id', $contractId)->first();
        }, attempts: 3);
    }

    public function createRule(User $actor, string $contractId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.data_quality.manage');

        return DB::transaction(function () use ($actor, $contractId, $input): array {
            DB::table('tenant_data_quality_contracts')->where('id', $contractId)->where('status', 'published')->firstOrFail();
            $existing = DB::table('tenant_data_quality_rules')
                ->where('contract_id', $contractId)
                ->where('rule_code', $input['rule_code'])
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if (! hash_equals($existing->rule_checksum, $input['rule_checksum'])) {
                    throw ValidationException::withMessages([
                        'rule_code' => 'Published data-quality rule codes are immutable; publish a new contract version.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $id = (string) Str::uuid7();
            DB::table('tenant_data_quality_rules')->insert([
                'id' => $id,
                'tenant_id' => $this->tenantContext->tenantId(),
                'contract_id' => $contractId,
                'rule_code' => $input['rule_code'],
                'rule_type' => $input['rule_type'],
                'severity' => $input['severity'],
                'rule_definition' => json_encode($input['rule_definition']),
                'rule_checksum' => $input['rule_checksum'],
                'blocking' => $input['blocking'],
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'data_quality.rule.created', 'data_quality_rule', $id, $input['rule_checksum']);

            return ['data' => DB::table('tenant_data_quality_rules')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function startRun(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.data_quality.run');

        return DB::transaction(function () use ($actor, $input): array {
            $contract = DB::table('tenant_data_quality_contracts')
                ->where('id', $input['contract_id'])
                ->where('status', 'published')
                ->lockForUpdate()
                ->firstOrFail();
            if (! hash_equals($contract->schema_checksum, $input['schema_checksum'])) {
                throw ValidationException::withMessages([
                    'schema_checksum' => 'Profiling requires the exact published data-contract checksum.',
                ]);
            }

            $keyHash = $this->hash($input['run_key']);
            $existing = DB::table('tenant_data_quality_runs')
                ->where('tenant_id', $this->tenantContext->tenantId())
                ->where('run_key_hash', $keyHash)
                ->first();
            if ($existing) {
                if (! hash_equals($existing->source_snapshot_checksum, $input['source_snapshot_checksum'])) {
                    throw ValidationException::withMessages([
                        'run_key' => 'Profiling-run replay has conflicting source-snapshot evidence.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $ruleCount = (int) DB::table('tenant_data_quality_rules')
                ->where('contract_id', $contract->id)
                ->where('status', 'active')
                ->count();
            if ($ruleCount === 0 || $input['expected_rule_count'] !== $ruleCount) {
                throw ValidationException::withMessages([
                    'expected_rule_count' => 'Profiling requires complete active-rule coverage for the published contract.',
                ]);
            }

            $id = (string) Str::uuid7();
            DB::table('tenant_data_quality_runs')->insert([
                'id' => $id,
                'tenant_id' => $this->tenantContext->tenantId(),
                'contract_id' => $contract->id,
                'run_key_hash' => $keyHash,
                'source_system' => $input['source_system'],
                'source_snapshot_checksum' => $input['source_snapshot_checksum'],
                'profiled_row_count' => $input['profiled_row_count'],
                'expected_rule_count' => $ruleCount,
                'status' => 'running',
                'started_at' => $input['started_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'data_quality.run.started', 'data_quality_run', $id, $input['source_snapshot_checksum']);

            return ['data' => DB::table('tenant_data_quality_runs')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function recordRuleResult(User $actor, string $runId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.data_quality.run');

        return DB::transaction(function () use ($actor, $runId, $input): array {
            $run = DB::table('tenant_data_quality_runs')->where('id', $runId)->lockForUpdate()->firstOrFail();
            DB::table('tenant_data_quality_rules')->where('id', $input['rule_id'])->where('contract_id', $run->contract_id)->firstOrFail();
            if ($input['evaluated_row_count'] !== $input['passed_row_count'] + $input['failed_row_count']
                || $input['evaluated_row_count'] > $run->profiled_row_count) {
                throw ValidationException::withMessages([
                    'result' => 'Rule-result totals must balance and remain within the profiled snapshot.',
                ]);
            }

            $existing = DB::table('tenant_data_quality_rule_results')
                ->where('run_id', $runId)
                ->where('rule_id', $input['rule_id'])
                ->first();
            if ($existing) {
                if (! hash_equals($existing->result_checksum, $input['result_checksum'])) {
                    throw ValidationException::withMessages([
                        'rule_id' => 'Rule-result replay has conflicting evidence.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $id = (string) Str::uuid7();
            DB::table('tenant_data_quality_rule_results')->insert([
                'id' => $id,
                'tenant_id' => $this->tenantContext->tenantId(),
                'run_id' => $runId,
                'rule_id' => $input['rule_id'],
                'evaluated_row_count' => $input['evaluated_row_count'],
                'passed_row_count' => $input['passed_row_count'],
                'failed_row_count' => $input['failed_row_count'],
                'failure_sample_checksum' => $input['failure_sample_checksum'] ?? null,
                'result_checksum' => $input['result_checksum'],
                'observed_at' => $input['observed_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $completed = (int) $run->completed_rule_count + 1;
            DB::table('tenant_data_quality_runs')->where('id', $runId)->update([
                'completed_rule_count' => $completed,
                'failed_rule_count' => (int) $run->failed_rule_count + ($input['failed_row_count'] > 0 ? 1 : 0),
                'status' => $completed === (int) $run->expected_rule_count ? 'profiled' : 'running',
                'completed_at' => $completed === (int) $run->expected_rule_count ? $input['observed_at'] : null,
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'data_quality.rule_result.recorded', 'data_quality_rule_result', $id, $input['result_checksum']);

            return ['data' => DB::table('tenant_data_quality_rule_results')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function triageException(User $actor, string $exceptionId, array $input): object
    {
        Gate::forUser($actor)->authorize('platform.data_quality.triage');

        return DB::transaction(function () use ($actor, $exceptionId, $input): object {
            $exception = DB::table('tenant_data_quality_exceptions')->where('id', $exceptionId)->lockForUpdate()->firstOrFail();
            if (! in_array($exception->status, ['open', 'assigned'], true)
                || ! hash_equals($exception->evidence_checksum, $input['evidence_checksum'])) {
                throw ValidationException::withMessages([
                    'exception' => 'Exception triage requires an open record and its exact evidence checksum.',
                ]);
            }

            DB::table('tenant_data_quality_exceptions')->where('id', $exceptionId)->update([
                'assigned_steward_hash' => $this->hash($input['steward_reference']),
                'disposition_code' => $input['disposition_code'],
                'status' => $input['disposition_code'] === 'accept_with_evidence' ? 'accepted' : 'assigned',
                'resolved_at' => $input['disposition_code'] === 'accept_with_evidence' ? now() : null,
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'data_quality.exception.triaged', 'data_quality_exception', $exceptionId, $input['triage_evidence_checksum']);

            return DB::table('tenant_data_quality_exceptions')->where('id', $exceptionId)->first();
        }, attempts: 3);
    }

    public function decideDuplicateCluster(User $actor, string $clusterId, array $input): object
    {
        Gate::forUser($actor)->authorize('platform.data_quality.approve');

        return DB::transaction(function () use ($actor, $clusterId, $input): object {
            $cluster = DB::table('tenant_duplicate_clusters')->where('id', $clusterId)->lockForUpdate()->firstOrFail();
            $actorHash = $this->actorHash($actor);
            $members = json_decode($cluster->member_reference_hashes, true, flags: JSON_THROW_ON_ERROR);
            if ($cluster->status !== 'reviewed'
                || hash_equals($cluster->requested_by_hash, $actorHash)
                || ! hash_equals($cluster->evidence_checksum, $input['evidence_checksum'])
                || ($input['decision'] === 'merge' && ! in_array($input['survivor_reference_hash'], $members, true))) {
                throw ValidationException::withMessages([
                    'cluster' => 'Duplicate resolution requires reviewed evidence, a separate approver and an in-cluster survivor.',
                ]);
            }

            DB::table('tenant_duplicate_clusters')->where('id', $clusterId)->update([
                'survivor_reference_hash' => $input['decision'] === 'merge' ? $input['survivor_reference_hash'] : null,
                'approved_by_hash' => $actorHash,
                'status' => $input['decision'] === 'merge' ? 'merge_approved' : 'kept_separate',
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'data_quality.duplicate.decided', 'duplicate_cluster', $clusterId, $input['decision_evidence_checksum']);

            return DB::table('tenant_duplicate_clusters')->where('id', $clusterId)->first();
        }, attempts: 3);
    }

    public function createRemediationPlan(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.data_quality.remediate');

        return DB::transaction(function () use ($actor, $input): array {
            $keyHash = $this->hash($input['plan_key']);
            $existing = DB::table('tenant_data_remediation_plans')
                ->where('tenant_id', $this->tenantContext->tenantId())
                ->where('plan_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if (! hash_equals($existing->preview_checksum, $input['preview_checksum'])
                    || ! hash_equals($existing->rollback_checkpoint_checksum, $input['rollback_checkpoint_checksum'])
                    || (int) $existing->expected_action_count !== (int) $input['expected_action_count']) {
                    throw ValidationException::withMessages([
                        'plan_key' => 'Remediation-plan replay has conflicting execution evidence.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }
            if (Carbon::parse($input['expires_at'])->isPast()) {
                throw ValidationException::withMessages([
                    'expires_at' => 'Remediation approval evidence must not already be expired.',
                ]);
            }

            $id = (string) Str::uuid7();
            DB::table('tenant_data_remediation_plans')->insert([
                'id' => $id,
                'tenant_id' => $this->tenantContext->tenantId(),
                'plan_key_hash' => $keyHash,
                'domain_code' => $input['domain_code'],
                'exception_count' => $input['exception_count'],
                'expected_action_count' => $input['expected_action_count'],
                'preview_checksum' => $input['preview_checksum'],
                'rollback_checkpoint_checksum' => $input['rollback_checkpoint_checksum'],
                'requested_by_hash' => $this->actorHash($actor),
                'status' => 'pending_approval',
                'expires_at' => $input['expires_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'data_quality.remediation.staged', 'data_remediation_plan', $id, $input['preview_checksum']);

            return ['data' => DB::table('tenant_data_remediation_plans')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function approveRemediationPlan(User $actor, string $planId, array $input): object
    {
        Gate::forUser($actor)->authorize('platform.data_quality.approve');

        return DB::transaction(function () use ($actor, $planId, $input): object {
            $plan = DB::table('tenant_data_remediation_plans')->where('id', $planId)->lockForUpdate()->firstOrFail();
            if ($plan->status !== 'pending_approval'
                || hash_equals($plan->requested_by_hash, $this->actorHash($actor))
                || Carbon::parse($plan->expires_at)->isPast()
                || ! hash_equals($plan->preview_checksum, $input['preview_checksum'])
                || ! hash_equals($plan->rollback_checkpoint_checksum, $input['rollback_checkpoint_checksum'])) {
                throw ValidationException::withMessages([
                    'plan' => 'Remediation approval requires unexpired preview, rollback evidence and a separate actor.',
                ]);
            }

            DB::table('tenant_data_remediation_plans')->where('id', $planId)->update([
                'approved_by_hash' => $this->actorHash($actor),
                'status' => 'approved',
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'data_quality.remediation.approved', 'data_remediation_plan', $planId, $input['approval_evidence_checksum']);

            return DB::table('tenant_data_remediation_plans')->where('id', $planId)->first();
        }, attempts: 3);
    }

    public function recordRemediationAction(User $actor, string $planId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.data_quality.execute');

        return DB::transaction(function () use ($actor, $planId, $input): array {
            $plan = DB::table('tenant_data_remediation_plans')->where('id', $planId)->lockForUpdate()->firstOrFail();

            $existing = DB::table('tenant_data_remediation_actions')
                ->where('tenant_id', $this->tenantContext->tenantId())
                ->where('execution_receipt_checksum', $input['execution_receipt_checksum'])
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ((string) $existing->plan_id !== $planId
                    || (int) $existing->sequence !== (int) $input['sequence']
                    || (int) $existing->affected_row_count !== (int) $input['affected_row_count']
                    || ! hash_equals($existing->before_checksum, $input['before_checksum'])
                    || ! hash_equals($existing->after_checksum, $input['after_checksum'])) {
                    throw ValidationException::withMessages([
                        'execution_receipt_checksum' => 'Remediation-action replay has conflicting execution evidence.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            if ($plan->status !== 'approved' || Carbon::parse($plan->expires_at)->isPast()) {
                throw ValidationException::withMessages([
                    'plan' => 'Only an unexpired approved remediation plan may execute.',
                ]);
            }
            $latestSequence = (int) DB::table('tenant_data_remediation_actions')->where('plan_id', $planId)->max('sequence');
            if ($input['sequence'] !== $latestSequence + 1 || $input['sequence'] > $plan->expected_action_count) {
                throw ValidationException::withMessages([
                    'sequence' => 'Remediation actions must be bounded and strictly monotonic.',
                ]);
            }

            $id = (string) Str::uuid7();
            DB::table('tenant_data_remediation_actions')->insert([
                'id' => $id,
                'tenant_id' => $this->tenantContext->tenantId(),
                'plan_id' => $planId,
                'sequence' => $input['sequence'],
                'affected_row_count' => $input['affected_row_count'],
                'before_checksum' => $input['before_checksum'],
                'after_checksum' => $input['after_checksum'],
                'execution_receipt_checksum' => $input['execution_receipt_checksum'],
                'status' => 'verified',
                'executed_at' => $input['executed_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if ($input['sequence'] === (int) $plan->expected_action_count) {
                DB::table('tenant_data_remediation_plans')->where('id', $planId)->update([
                    'status' => 'executed',
                    'updated_at' => now(),
                ]);
            }
            $this->receipt($actor, 'data_quality.remediation.action_verified', 'data_remediation_action', $id, $input['execution_receipt_checksum']);

            return ['data' => DB::table('tenant_data_remediation_actions')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 5);
    }

    public function reconcile(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.data_quality.reconcile');
        if ($input['control_count'] !== 20
            || $input['passed_control_count'] !== 20
            || $input['blocking_item_count'] !== 0) {
            throw ValidationException::withMessages([
                'reconciliation' => 'Data-quality reconciliation requires 20 passing controls and zero blockers.',
            ]);
        }

        return DB::transaction(function () use ($actor, $input): array {
            $keyHash = $this->hash($input['reconciliation_key']);
            $existing = DB::table('tenant_data_quality_reconciliations')
                ->where('tenant_id', $this->tenantContext->tenantId())
                ->where('reconciliation_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if (! hash_equals($existing->report_checksum, $input['report_checksum'])) {
                    throw ValidationException::withMessages([
                        'reconciliation_key' => 'Data-quality reconciliation replay has conflicting evidence.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $id = (string) Str::uuid7();
            DB::table('tenant_data_quality_reconciliations')->insert([
                'id' => $id,
                'tenant_id' => $this->tenantContext->tenantId(),
                'reconciliation_key_hash' => $keyHash,
                ...collect($input)->except(['reconciliation_key'])->all(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'data_quality.reconciled', 'data_quality_reconciliation', $id, $input['report_checksum']);

            return ['data' => DB::table('tenant_data_quality_reconciliations')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    private function receipt(User $actor, string $event, string $aggregateType, string $aggregateId, string $evidenceChecksum): void
    {
        DB::table('tenant_data_quality_audit_receipts')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $this->tenantContext->tenantId(),
            'event_code' => $event,
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'actor_hash' => $this->actorHash($actor),
            'evidence_checksum' => $evidenceChecksum,
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function actorHash(User $actor): string
    {
        return $this->hash($this->tenantContext->tenantId().'|'.$actor->getAuthIdentifier());
    }

    private function hash(string $value): string
    {
        return hash('sha256', $value);
    }
}
