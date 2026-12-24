<?php

namespace App\Domain\DataLifecycle\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\DataLifecycle\Support\DataLifecycleEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RecordTenantDataLifecycleReconciliation
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array{run:object,replayed:bool} */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.data_lifecycle.reconcile');
        $tenantId = $this->tenantContext->tenantId();
        $runKeyHash = DataLifecycleEvidence::referenceHash($input['run_key']);

        return DB::transaction(function () use ($actor, $tenantId, $input, $runKeyHash): array {
            $existing = DB::table('tenant_data_lifecycle_reconciliation_runs')
                ->where('tenant_id', $tenantId)
                ->where('run_key_hash', $runKeyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->report_checksum !== $input['report_checksum']) {
                    throw ValidationException::withMessages([
                        'run_key' => 'Data-lifecycle reconciliation was replayed with a different report.',
                    ]);
                }

                return ['run' => $existing, 'replayed' => true];
            }

            $status = (int) $input['source_row_count'] === (int) $input['target_row_count']
                && (int) $input['blocking_item_count'] === 0
                    ? 'passed'
                    : 'blocked';
            $id = (string) Str::uuid7();
            DB::table('tenant_data_lifecycle_reconciliation_runs')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'run_key_hash' => $runKeyHash,
                'source_system' => $input['source_system'],
                'source_checksum' => $input['source_checksum'],
                'source_row_count' => $input['source_row_count'],
                'target_row_count' => $input['target_row_count'],
                'retention_policy_count' => $input['retention_policy_count'],
                'legal_hold_count' => $input['legal_hold_count'],
                'subject_request_count' => $input['subject_request_count'],
                'export_job_count' => $input['export_job_count'],
                'offboarding_request_count' => $input['offboarding_request_count'],
                'destruction_receipt_count' => $input['destruction_receipt_count'],
                'audit_receipt_count' => $input['audit_receipt_count'],
                'blocking_item_count' => $input['blocking_item_count'],
                'status' => $status,
                'report_checksum' => $input['report_checksum'],
                'reconciled_at' => $input['reconciled_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.data_lifecycle.reconciliation.recorded',
                'aggregate_type' => 'tenant_data_lifecycle_reconciliation_run',
                'aggregate_id' => $id,
                'after' => ['status' => $status, 'report_checksum' => $input['report_checksum']],
                'occurred_at' => now(),
            ]);

            return [
                'run' => DB::table('tenant_data_lifecycle_reconciliation_runs')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
