<?php

namespace App\Domain\Onboarding\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Onboarding\Support\OnboardingEvidence;
use App\Domain\Onboarding\Support\OnboardingSteps;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RecordTenantOnboardingStep
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array{step:object,replayed:bool} */
    public function handle(User $actor, string $tenantId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.onboarding.manage');
        abort_unless($tenantId === $this->tenantContext->tenantId(), 404);

        return DB::transaction(function () use ($actor, $tenantId, $input): array {
            $run = DB::table('tenant_onboarding_runs')
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->firstOrFail();

            if (! OnboardingSteps::isRequired($input['step_key'], $run->data_setup_mode)) {
                throw ValidationException::withMessages([
                    'step_key' => 'The onboarding step is not part of this school setup contract.',
                ]);
            }
            if (in_array($input['step_key'], ['fresh_database', 'owner_identity', 'academic_setup', 'launch_readiness'], true) && $run->data_setup_mode === 'fresh_start') {
                throw ValidationException::withMessages([
                    'step_key' => 'Fresh school evidence is system managed; use the native academic and launch-preflight actions.',
                ]);
            }

            if ($run->status === 'activated') {
                throw ValidationException::withMessages([
                    'step_key' => 'Activated onboarding evidence cannot be rewritten.',
                ]);
            }

            $existing = DB::table('tenant_onboarding_steps')
                ->where('tenant_onboarding_run_id', $run->id)
                ->where('step_key', $input['step_key'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ($existing->evidence_checksum !== $input['evidence_checksum']) {
                    throw ValidationException::withMessages([
                        'step_key' => 'This onboarding step is already locked to different evidence.',
                    ]);
                }

                return ['step' => $existing, 'replayed' => true];
            }

            if ($input['step_key'] === 'import_rehearsal') {
                $approvedImport = DB::table('tenant_import_plans')
                    ->where('tenant_id', $tenantId)
                    ->where('tenant_onboarding_run_id', $run->id)
                    ->where('status', 'approved')
                    ->exists();
                if (! $approvedImport) {
                    throw ValidationException::withMessages([
                        'step_key' => 'Import rehearsal requires a separately approved import plan.',
                    ]);
                }
            }

            $id = (string) Str::uuid7();
            DB::table('tenant_onboarding_steps')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'tenant_onboarding_run_id' => $run->id,
                'step_key' => $input['step_key'],
                'status' => 'completed',
                'evidence_checksum' => $input['evidence_checksum'],
                'template_version' => $input['template_version'] ?? null,
                'evidence_summary' => isset($input['evidence_summary'])
                    ? json_encode($input['evidence_summary'], JSON_THROW_ON_ERROR)
                    : null,
                'completed_by_hash' => OnboardingEvidence::actorHash($actor),
                'completed_at' => $input['completed_at'],
                'created_at' => now(),
            ]);

            $completed = DB::table('tenant_onboarding_steps')
                ->where('tenant_onboarding_run_id', $run->id)
                ->where('status', 'completed')
                ->count();
            DB::table('tenant_onboarding_runs')->where('id', $run->id)->update([
                'completed_step_count' => $completed,
                'status' => $completed === count(OnboardingSteps::requiredFor($run->data_setup_mode)) ? 'ready_for_activation' : 'in_progress',
                'updated_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.onboarding.step.completed',
                'aggregate_type' => 'tenant_onboarding_step',
                'aggregate_id' => $id,
                'after' => [
                    'step_key' => $input['step_key'],
                    'evidence_checksum' => $input['evidence_checksum'],
                    'completed_step_count' => $completed,
                ],
                'occurred_at' => now(),
            ]);

            return [
                'step' => DB::table('tenant_onboarding_steps')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
