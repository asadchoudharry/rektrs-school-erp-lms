<?php

namespace App\Domain\Onboarding\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Onboarding\Support\FreshSchoolLaunchReadiness;
use App\Domain\Onboarding\Support\OnboardingEvidence;
use App\Domain\Onboarding\Support\OnboardingSteps;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class VerifyFreshSchoolLaunchReadiness
{
    public function __construct(private readonly TenantContext $context) {}

    /** @return array{step:object,replayed:bool} */
    public function handle(User $actor, string $tenantId): array
    {
        Gate::forUser($actor)->authorize('platform.onboarding.manage');
        abort_unless($tenantId === $this->context->tenantId(), 404);

        return DB::transaction(function () use ($actor, $tenantId): array {
            $run = DB::table('tenant_onboarding_runs')->where('tenant_id', $tenantId)
                ->lockForUpdate()->firstOrFail();
            if ($run->data_setup_mode !== 'fresh_start'
                || ! in_array($run->status, ['in_progress', 'ready_for_activation'], true)) {
                throw ValidationException::withMessages([
                    'launch_readiness' => 'A fresh onboarding school is required.',
                ]);
            }

            $checksum = OnboardingEvidence::checksum(FreshSchoolLaunchReadiness::snapshot($run));
            $existing = DB::table('tenant_onboarding_steps')->where('tenant_id', $tenantId)
                ->where('tenant_onboarding_run_id', $run->id)
                ->where('step_key', 'launch_readiness')->lockForUpdate()->first();
            if ($existing !== null) {
                if (! hash_equals((string) $existing->evidence_checksum, $checksum)) {
                    throw ValidationException::withMessages([
                        'launch_readiness' => 'School readiness changed since preflight; investigate before approval.',
                    ]);
                }

                return ['step' => $existing, 'replayed' => true];
            }

            $id = (string) Str::uuid7();
            DB::table('tenant_onboarding_steps')->insert([
                'id' => $id, 'tenant_id' => $tenantId,
                'tenant_onboarding_run_id' => $run->id,
                'step_key' => 'launch_readiness', 'status' => 'completed',
                'evidence_checksum' => $checksum,
                'evidence_summary' => json_encode([
                    'source' => 'server_preflight',
                    'checks' => ['owner', 'academics', 'fresh_database', 'commercial'],
                    'external_provider_uat' => 'not_included',
                ], JSON_THROW_ON_ERROR),
                'completed_by_hash' => OnboardingEvidence::actorHash($actor),
                'completed_at' => now(), 'created_at' => now(),
            ]);
            $count = DB::table('tenant_onboarding_steps')->where('tenant_id', $tenantId)
                ->where('tenant_onboarding_run_id', $run->id)->where('status', 'completed')->count();
            DB::table('tenant_onboarding_runs')->where('id', $run->id)->update([
                'completed_step_count' => $count,
                'status' => $count === count(OnboardingSteps::FRESH_START) ? 'ready_for_activation' : 'in_progress',
                'updated_at' => now(),
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $tenantId, 'actor_id' => $actor->getKey(),
                'action' => 'platform.fresh_school.launch.preflight_verified',
                'aggregate_type' => 'tenant_onboarding_step', 'aggregate_id' => $id,
                'after' => ['step_key' => 'launch_readiness', 'status' => 'completed'],
                'metadata' => ['readiness_checksum' => $checksum],
                'occurred_at' => now(),
            ]);

            return ['step' => DB::table('tenant_onboarding_steps')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }
}
