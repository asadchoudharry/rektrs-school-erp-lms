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

final class CreateTenantImportPlan
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array{plan:object,replayed:bool} */
    public function handle(User $actor, string $tenantId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.onboarding.manage');
        abort_unless($tenantId === $this->tenantContext->tenantId(), 404);

        return DB::transaction(function () use ($actor, $tenantId, $input): array {
            $run = DB::table('tenant_onboarding_runs')
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->firstOrFail();
            if ($run->data_setup_mode === 'fresh_start') {
                throw ValidationException::withMessages([
                    'import_plan' => 'Fresh SaaS school activation does not accept legacy data import plans.',
                ]);
            }
            $existing = DB::table('tenant_import_plans')
                ->where('tenant_id', $tenantId)
                ->where('import_key', $input['import_key'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ($existing->report_checksum !== $input['report_checksum']) {
                    throw ValidationException::withMessages([
                        'import_key' => 'Import key was replayed with a different report.',
                    ]);
                }

                return ['plan' => $existing, 'replayed' => true];
            }

            $id = (string) Str::uuid7();
            DB::table('tenant_import_plans')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'tenant_onboarding_run_id' => $run->id,
                'import_key' => $input['import_key'],
                'source_system' => $input['source_system'],
                'template_version' => $input['template_version'],
                'selected_domains' => json_encode(array_values($input['selected_domains']), JSON_THROW_ON_ERROR),
                'status' => 'pending_review',
                'source_checksum' => $input['source_checksum'],
                'mapping_checksum' => $input['mapping_checksum'],
                'source_row_count' => $input['source_row_count'],
                'target_row_count' => $input['target_row_count'],
                'blocking_item_count' => $input['blocking_item_count'],
                'report_checksum' => $input['report_checksum'],
                'requested_by_hash' => OnboardingEvidence::actorHash($actor),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.onboarding.import.requested',
                'aggregate_type' => 'tenant_import_plan',
                'aggregate_id' => $id,
                'after' => [
                    'source_system' => $input['source_system'],
                    'template_version' => $input['template_version'],
                    'report_checksum' => $input['report_checksum'],
                ],
                'occurred_at' => now(),
            ]);

            return [
                'plan' => DB::table('tenant_import_plans')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
