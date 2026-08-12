<?php

namespace App\Domain\Entitlements\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Entitlements\Support\EntitlementEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ApproveTenantFeatureControl
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function handle(User $actor, string $controlId, string $approvalChecksum): object
    {
        Gate::forUser($actor)->authorize('platform.entitlements.controls.approve');

        return DB::transaction(function () use ($actor, $controlId, $approvalChecksum): object {
            $control = DB::table('tenant_feature_control_requests')
                ->where('id', $controlId)
                ->lockForUpdate()
                ->first();
            abort_unless($control, 404);
            abort_unless($control->tenant_id === $this->tenantContext->tenantId(), 404);

            $actorHash = EntitlementEvidence::actorHash($actor);
            if ($control->requested_by_hash === $actorHash) {
                throw ValidationException::withMessages([
                    'approval' => 'Feature-control request and approval require different actors.',
                ]);
            }
            if ($control->status === 'active') {
                return $control;
            }
            if ($control->status !== 'pending' || now()->greaterThanOrEqualTo($control->expires_at)) {
                throw ValidationException::withMessages([
                    'status' => 'Only an unexpired pending feature control can activate.',
                ]);
            }

            DB::table('tenant_feature_control_requests')
                ->where('tenant_id', $control->tenant_id)
                ->where('feature_key', $control->feature_key)
                ->where('control_type', $control->control_type)
                ->where('status', 'active')
                ->update(['status' => 'superseded', 'updated_at' => now()]);
            DB::table('tenant_feature_control_requests')->where('id', $controlId)->update([
                'status' => 'active',
                'approved_by_hash' => $actorHash,
                'approval_evidence_checksum' => $approvalChecksum,
                'approved_at' => now(),
                'updated_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $control->tenant_id,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.entitlements.control.activated',
                'aggregate_type' => 'tenant_feature_control',
                'aggregate_id' => $controlId,
                'after' => [
                    'feature_key' => $control->feature_key,
                    'control_type' => $control->control_type,
                    'desired_state' => $control->desired_state,
                    'approval_evidence_checksum' => $approvalChecksum,
                ],
                'occurred_at' => now(),
            ]);

            return DB::table('tenant_feature_control_requests')->where('id', $controlId)->first();
        }, attempts: 3);
    }
}
