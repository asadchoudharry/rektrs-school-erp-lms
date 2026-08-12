<?php

namespace App\Domain\Entitlements\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Entitlements\Support\EntitlementEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ApproveTenantEntitlementOverride
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function handle(User $actor, string $overrideId, string $approvalChecksum): object
    {
        Gate::forUser($actor)->authorize('platform.entitlements.overrides.approve');

        return DB::transaction(function () use ($actor, $overrideId, $approvalChecksum): object {
            $override = DB::table('tenant_entitlement_override_requests')
                ->where('id', $overrideId)
                ->lockForUpdate()
                ->first();
            abort_unless($override, 404);
            abort_unless($override->tenant_id === $this->tenantContext->tenantId(), 404);

            $actorHash = EntitlementEvidence::actorHash($actor);
            if ($override->requested_by_hash === $actorHash) {
                throw ValidationException::withMessages([
                    'approval' => 'Entitlement override request and approval require different actors.',
                ]);
            }
            if ($override->status === 'approved') {
                return $override;
            }
            if ($override->status !== 'pending' || now()->greaterThanOrEqualTo($override->expires_at)) {
                throw ValidationException::withMessages([
                    'status' => 'Only an unexpired pending override can be approved.',
                ]);
            }

            $entitlement = DB::table('feature_entitlements')
                ->where('tenant_id', $override->tenant_id)
                ->where('feature_key', $override->feature_key)
                ->lockForUpdate()
                ->first();
            abort_unless($entitlement, 404);

            if ((int) $entitlement->version !== (int) $override->expected_entitlement_version) {
                throw ValidationException::withMessages([
                    'expected_entitlement_version' => 'Entitlement changed after the override request.',
                ]);
            }

            DB::table('feature_entitlements')->where('id', $entitlement->id)->update([
                'enabled' => $override->desired_enabled,
                'source' => 'tenant_override',
                'limits' => $override->desired_limits,
                'metadata' => json_encode([
                    'reason_code' => $override->reason_code,
                    'request_checksum' => $override->request_checksum,
                    'approval_evidence_checksum' => $approvalChecksum,
                ], JSON_THROW_ON_ERROR),
                'version' => ((int) $entitlement->version) + 1,
                'override_expires_at' => $override->expires_at,
                'updated_at' => now(),
            ]);
            DB::table('tenant_entitlement_override_requests')->where('id', $overrideId)->update([
                'status' => 'approved',
                'approved_by_hash' => $actorHash,
                'approval_evidence_checksum' => $approvalChecksum,
                'approved_at' => now(),
                'updated_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $override->tenant_id,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.entitlements.override.approved',
                'aggregate_type' => 'tenant_entitlement_override',
                'aggregate_id' => $overrideId,
                'after' => [
                    'feature_key' => $override->feature_key,
                    'entitlement_version' => ((int) $entitlement->version) + 1,
                    'approval_evidence_checksum' => $approvalChecksum,
                ],
                'occurred_at' => now(),
            ]);

            return DB::table('tenant_entitlement_override_requests')->where('id', $overrideId)->first();
        }, attempts: 3);
    }
}
