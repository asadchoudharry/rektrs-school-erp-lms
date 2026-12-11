<?php

namespace App\Domain\Onboarding\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Onboarding\Support\FreshSchoolLaunchReadiness;
use App\Domain\Onboarding\Support\OnboardingEvidence;
use App\Domain\Onboarding\Support\OnboardingReadiness;
use App\Domain\Onboarding\Support\SystemActor;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ApproveTenantActivation
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function handle(User $actor, string $requestId, ?string $evidenceChecksum = null, bool $approvalConfirmed = false): object
    {
        Gate::forUser($actor)->authorize('platform.onboarding.approve');

        return DB::transaction(function () use ($actor, $requestId, $evidenceChecksum, $approvalConfirmed): object {
            $tenantId = $this->tenantContext->tenantId();
            $run = DB::table('tenant_onboarding_runs')->where('tenant_id', $tenantId)->lockForUpdate()->firstOrFail();
            $request = DB::table('tenant_activation_requests')
                ->where('tenant_id', $tenantId)
                ->where('id', $requestId)
                ->lockForUpdate()
                ->firstOrFail();
            $actorHash = OnboardingEvidence::actorHash($actor);

            // A fresh SaaS school may be reviewed by the only MFA-verified
            // platform super admin, even if that admin filed the request.
            // Historical/legacy governed approval still requires maker-checker.
            $isFreshSchool = $run->data_setup_mode === 'fresh_start';
            if (! $isFreshSchool && $request->requested_by_hash === $actorHash) {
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

            $automated = false;
            if ($isFreshSchool) {
                $canSingleApprove = $actor->platform_role === 'platform_super_admin'
                    && $actor->platform_mfa_verified_at !== null && $approvalConfirmed;
                $automated = SystemActor::allows($actor, 'platform.onboarding.approve')
                    && DB::table('self_service_onboarding_requests')->where('provisioned_tenant_id', $tenantId)->exists();
                if ($automated) {
                    $current = OnboardingEvidence::checksum(FreshSchoolLaunchReadiness::snapshot($run));
                    if (! hash_equals((string) $request->readiness_checksum, $current)) {
                        throw ValidationException::withMessages(['approval' => 'Readiness changed.']);
                    }
                }
                if (! $canSingleApprove && ! $automated) {
                    throw ValidationException::withMessages([
                        'approval' => 'An MFA-verified Platform Super Admin must explicitly confirm this activation.',
                    ]);
                }
                // Bind single-admin consent to the current, locked readiness
                // request instead of accepting a human-entered arbitrary hash.
                $evidenceChecksum = OnboardingEvidence::checksum([
                    'mode' => $automated ? 'self_service_server_preflight' : 'fresh_saas_single_admin',
                    'tenant_id' => $tenantId,
                    'request_id' => (string) $request->id,
                    'readiness_checksum' => (string) $request->readiness_checksum,
                    'reviewer_hash' => $actorHash,
                    'confirmed' => ! $automated,
                ]);
            } else {
                $hasLegacyEvidence = is_string($evidenceChecksum)
                    && preg_match('/^[a-f0-9]{64}$/', $evidenceChecksum) === 1;
                if (! $hasLegacyEvidence) {
                    throw ValidationException::withMessages([
                        'approval' => 'Valid approval evidence is required for legacy onboarding.',
                    ]);
                }
            }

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
                'metadata' => [
                    'approval_mode' => $isFreshSchool ? ($automated ? 'self_service_server_preflight' : 'fresh_saas_single_admin') : 'legacy_independent_review',
                    'requester_is_reviewer' => $request->requested_by_hash === $actorHash,
                    'explicit_review_confirmed' => $isFreshSchool && ! $automated,
                ],
                'occurred_at' => now(),
            ]);

            return DB::table('tenant_activation_requests')->where('id', $request->id)->first();
        }, attempts: 3);
    }
}
