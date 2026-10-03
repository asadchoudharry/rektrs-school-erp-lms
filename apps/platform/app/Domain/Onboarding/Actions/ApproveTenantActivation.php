<?php

namespace App\Domain\Onboarding\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Onboarding\Support\OnboardingEvidence;
use App\Domain\Onboarding\Support\OnboardingReadiness;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ApproveTenantActivation
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function handle(User $actor, string $requestId, string $evidenceChecksum): object
    {
        Gate::forUser($actor)->authorize('platform.onboarding.approve');

        return DB::transaction(function () use ($actor, $requestId, $evidenceChecksum): object {
            $tenantId = $this->tenantContext->tenantId();
            $run = DB::table('tenant_onboarding_runs')->where('tenant_id', $tenantId)->lockForUpdate()->firstOrFail();
            $request = DB::table('tenant_activation_requests')
                ->where('tenant_id', $tenantId)
                ->where('id', $requestId)
                ->lockForUpdate()
                ->firstOrFail();
            $actorHash = OnboardingEvidence::actorHash($actor);

            if ($request->requested_by_hash === $actorHash) {
                throw ValidationException::withMessages([
                    'approval' => 'Activation request and approval require different actors.',
                ]);
            }
            if ($request->status === 'approved') {
                return $request;
            }
            if ($request->status !== 'pending_approval') {
                throw ValidationException::withMessages([
                    'approval' => 'Only a pending activation request can be approved.',
                ]);
            }
            if ($request->tenant_onboarding_run_id !== $run->id) {
                throw ValidationException::withMessages(['approval' => 'Activation request belongs to another setup run.']);
            }
            OnboardingReadiness::assertReady($run);

            DB::table('tenant_activation_requests')->where('id', $request->id)->update([
                'status' => 'approved',
                'approved_by_hash' => $actorHash,
                'approval_evidence_checksum' => $evidenceChecksum,
                'approved_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tenant_onboarding_runs')->where('id', $request->tenant_onboarding_run_id)->update([
                'status' => 'activated',
                'activated_by_hash' => $actorHash,
                'activation_evidence_checksum' => $evidenceChecksum,
                'activated_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tenants')->where('id', $tenantId)->update(['status' => 'active', 'updated_at' => now()]);
            DB::table('institutions')->where('tenant_id', $tenantId)->update(['status' => 'active', 'updated_at' => now()]);
            DB::table('campuses')->where('tenant_id', $tenantId)->update(['status' => 'active', 'updated_at' => now()]);

            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.onboarding.activation.approved',
                'aggregate_type' => 'tenant',
                'aggregate_id' => $tenantId,
                'after' => ['status' => 'active', 'approval_evidence_checksum' => $evidenceChecksum],
                'occurred_at' => now(),
            ]);

            return DB::table('tenant_activation_requests')->where('id', $request->id)->first();
        }, attempts: 3);
    }
}
