<?php

namespace App\Domain\Entitlements\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RecordEntitlementReconciliation
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array{run:object,replayed:bool} */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.entitlements.reconcile');
        $tenantId = $this->tenantContext->tenantId();

        return DB::transaction(function () use ($actor, $tenantId, $input): array {
            $existing = DB::table('entitlement_reconciliation_runs')
                ->where('tenant_id', $tenantId)
                ->where('run_key', $input['run_key'])
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->report_checksum !== $input['report_checksum']) {
                    throw ValidationException::withMessages([
                        'run_key' => 'Reconciliation key was replayed with a different report.',
                    ]);
                }

                return ['run' => $existing, 'replayed' => true];
            }

            $status = (int) $input['source_row_count'] === (int) $input['target_row_count']
                && (int) $input['blocking_item_count'] === 0
                    ? 'passed'
                    : 'blocked';
            $id = (string) Str::uuid7();
            $now = now();
            DB::table('entitlement_reconciliation_runs')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'run_key' => $input['run_key'],
                'source_system' => $input['source_system'],
                'source_checksum' => $input['source_checksum'],
                'source_row_count' => $input['source_row_count'],
                'target_row_count' => $input['target_row_count'],
                'policy_count' => $input['policy_count'],
                'override_count' => $input['override_count'],
                'usage_event_count' => $input['usage_event_count'],
                'control_count' => $input['control_count'],
                'evaluation_count' => $input['evaluation_count'],
                'blocking_item_count' => $input['blocking_item_count'],
                'status' => $status,
                'report_checksum' => $input['report_checksum'],
                'reconciled_at' => $input['reconciled_at'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.entitlements.reconciliation.recorded',
                'aggregate_type' => 'entitlement_reconciliation_run',
                'aggregate_id' => $id,
                'after' => ['status' => $status, 'report_checksum' => $input['report_checksum']],
                'occurred_at' => $now,
            ]);

            return [
                'run' => DB::table('entitlement_reconciliation_runs')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
