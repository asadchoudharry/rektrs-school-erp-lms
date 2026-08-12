<?php

namespace App\Domain\Onboarding\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Onboarding\Support\OnboardingEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RecordTenantOnboardingReconciliation
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array{run:object,replayed:bool} */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.onboarding.reconcile');

        return DB::transaction(function () use ($actor, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $existing = DB::table('tenant_onboarding_reconciliation_runs')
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

            $passes = (int) $input['source_row_count'] === (int) $input['target_row_count']
                && (int) $input['required_step_count'] === (int) $input['completed_step_count']
                && (int) $input['blocking_item_count'] === 0;
            $id = (string) Str::uuid7();
            DB::table('tenant_onboarding_reconciliation_runs')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'run_key' => $input['run_key'],
                'source_system' => $input['source_system'],
                'status' => $passes ? 'passed' : 'blocked',
                'source_checksum' => $input['source_checksum'],
                'source_row_count' => $input['source_row_count'],
                'target_row_count' => $input['target_row_count'],
                'required_step_count' => $input['required_step_count'],
                'completed_step_count' => $input['completed_step_count'],
                'blocking_item_count' => $input['blocking_item_count'],
                'report_checksum' => $input['report_checksum'],
                'reconciled_at' => $input['reconciled_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.onboarding.reconciliation.recorded',
                'aggregate_type' => 'tenant_onboarding_reconciliation',
                'aggregate_id' => $id,
                'after' => [
                    'status' => $passes ? 'passed' : 'blocked',
                    'control_checksum' => OnboardingEvidence::checksum([
                        'source_rows' => $input['source_row_count'],
                        'target_rows' => $input['target_row_count'],
                        'required_steps' => $input['required_step_count'],
                        'completed_steps' => $input['completed_step_count'],
                        'blockers' => $input['blocking_item_count'],
                    ]),
                ],
                'occurred_at' => now(),
            ]);

            return [
                'run' => DB::table('tenant_onboarding_reconciliation_runs')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
