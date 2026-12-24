<?php

namespace App\Domain\Onboarding\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Onboarding\Support\OnboardingEvidence;
use App\Domain\Onboarding\Support\OnboardingReadiness;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RequestTenantActivation
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array{request:object,replayed:bool} */
    public function handle(User $actor, string $tenantId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.onboarding.manage');
        abort_unless($tenantId === $this->tenantContext->tenantId(), 404);

        return DB::transaction(function () use ($actor, $tenantId, $input): array {
            $run = DB::table('tenant_onboarding_runs')
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->firstOrFail();
            if ($run->status !== 'activated') {
                OnboardingReadiness::assertReady($run);
            }
            // Fresh schools derive the readiness fingerprint from their locked,
            // server-verified launch preflight. No client-supplied hash can
            // substitute for real readiness or influence activation evidence.
            if ($run->data_setup_mode === 'fresh_start') {
                $verified = DB::table('tenant_onboarding_steps')->where('tenant_id', $tenantId)
                    ->where('tenant_onboarding_run_id', $run->id)->where('step_key', 'launch_readiness')
                    ->where('status', 'completed')->value('evidence_checksum');
                if (! is_string($verified) || preg_match('/^[a-f0-9]{64}$/', $verified) !== 1) {
                    throw ValidationException::withMessages([
                        'activation' => 'A server-verified launch preflight is required.',
                    ]);
                }
                $input['readiness_checksum'] = $verified;
            }
            $existing = DB::table('tenant_activation_requests')
                ->where('tenant_id', $tenantId)
                ->where('request_key', $input['request_key'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ($existing->readiness_checksum !== $input['readiness_checksum']) {
                    throw ValidationException::withMessages([
                        'request_key' => 'Activation request key was replayed with different readiness evidence.',
                    ]);
                }

                return ['request' => $existing, 'replayed' => true];
            }

            if ($run->status === 'activated') {
                throw ValidationException::withMessages([
                    'activation' => 'An activated school cannot create another activation request.',
                ]);
            }

            if (DB::table('tenant_activation_requests')->where('tenant_id', $tenantId)
                ->where('tenant_onboarding_run_id', $run->id)->where('status', 'pending_approval')->exists()) {
                throw ValidationException::withMessages([
                    'request_key' => 'A pending activation request already exists. Refresh the current school setup.',
                ]);
            }

            $id = (string) Str::uuid7();
            $actorHash = OnboardingEvidence::actorHash($actor);
            DB::table('tenant_activation_requests')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'tenant_onboarding_run_id' => $run->id,
                'request_key' => $input['request_key'],
                'status' => 'pending_approval',
                'readiness_checksum' => $input['readiness_checksum'],
                'requested_by_hash' => $actorHash,
                'requested_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tenant_onboarding_runs')->where('id', $run->id)->update([
                'status' => 'pending_activation',
                'activation_requested_by_hash' => $actorHash,
                'activation_requested_at' => now(),
                'updated_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.onboarding.activation.requested',
                'aggregate_type' => 'tenant_activation_request',
                'aggregate_id' => $id,
                'after' => ['status' => 'pending_approval', 'readiness_checksum' => $input['readiness_checksum']],
                'occurred_at' => now(),
            ]);

            return [
                'request' => DB::table('tenant_activation_requests')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
