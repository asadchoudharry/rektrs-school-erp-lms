<?php

namespace App\Domain\PlatformBilling\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\PlatformBilling\Support\BillingEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RecordPlatformBillingReconciliation
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /**
     * @return array{run:object,replayed:bool}
     */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.billing.reconcile');

        return DB::transaction(function () use ($actor, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $existing = DB::table('platform_billing_reconciliation_runs')
                ->where('tenant_id', $tenantId)
                ->where('run_key', $input['run_key'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ($existing->report_checksum !== $input['report_checksum']) {
                    throw ValidationException::withMessages([
                        'run_key' => 'Reconciliation run key was replayed with a different report.',
                    ]);
                }

                return ['run' => $existing, 'replayed' => true];
            }

            $passes = (int) $input['source_row_count'] === (int) $input['target_row_count']
                && (int) $input['ledger_debit_minor'] === (int) $input['ledger_credit_minor']
                && (int) $input['unmatched_gateway_event_count'] === 0
                && (int) $input['blocking_item_count'] === 0;
            $status = $passes ? 'passed' : 'blocked';
            $id = (string) Str::uuid7();

            DB::table('platform_billing_reconciliation_runs')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'run_key' => $input['run_key'],
                'source_system' => $input['source_system'],
                'status' => $status,
                'source_checksum' => $input['source_checksum'],
                'source_row_count' => $input['source_row_count'],
                'target_row_count' => $input['target_row_count'],
                'invoice_total_minor' => $input['invoice_total_minor'],
                'ledger_debit_minor' => $input['ledger_debit_minor'],
                'ledger_credit_minor' => $input['ledger_credit_minor'],
                'gateway_event_count' => $input['gateway_event_count'],
                'unmatched_gateway_event_count' => $input['unmatched_gateway_event_count'],
                'blocking_item_count' => $input['blocking_item_count'],
                'report_checksum' => $input['report_checksum'],
                'reconciled_at' => $input['reconciled_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.billing.reconciliation.recorded',
                'aggregate_type' => 'platform_billing_reconciliation',
                'aggregate_id' => $id,
                'after' => [
                    'status' => $status,
                    'report_checksum' => $input['report_checksum'],
                    'control_checksum' => BillingEvidence::checksum([
                        'source_rows' => $input['source_row_count'],
                        'target_rows' => $input['target_row_count'],
                        'debits' => $input['ledger_debit_minor'],
                        'credits' => $input['ledger_credit_minor'],
                        'blockers' => $input['blocking_item_count'],
                    ]),
                ],
                'occurred_at' => now(),
            ]);

            return [
                'run' => DB::table('platform_billing_reconciliation_runs')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
