<?php

namespace App\Domain\DataLifecycle\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\DataLifecycle\Support\DataLifecycleEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ApproveTenantRetentionPolicy
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function handle(User $actor, string $policyId, string $approvalChecksum): object
    {
        Gate::forUser($actor)->authorize('platform.data_lifecycle.approve');
        $tenantId = $this->tenantContext->tenantId();

        return DB::transaction(function () use ($actor, $tenantId, $policyId, $approvalChecksum): object {
            $policy = DB::table('tenant_data_retention_policies')
                ->where('id', $policyId)
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->first();
            abort_unless($policy, 404);
            if ($policy->status === 'active') {
                return $policy;
            }
            if ($policy->status !== 'pending_approval') {
                throw ValidationException::withMessages(['status' => 'Only a pending retention policy can be approved.']);
            }

            $actorHash = DataLifecycleEvidence::actorHash($actor);
            if ($actorHash === $policy->requested_by_hash) {
                throw ValidationException::withMessages([
                    'approval' => 'Retention policy request and approval require different actors.',
                ]);
            }

            DB::table('tenant_data_retention_policies')
                ->where('tenant_id', $tenantId)
                ->where('status', 'active')
                ->update(['status' => 'superseded', 'updated_at' => now()]);
            DB::table('tenant_data_retention_policies')->where('id', $policyId)->update([
                'status' => 'active',
                'approved_by_hash' => $actorHash,
                'approval_evidence_checksum' => $approvalChecksum,
                'effective_at' => $policy->effective_at ?? now(),
                'approved_at' => now(),
                'updated_at' => now(),
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.data_lifecycle.retention_policy.approved',
                'aggregate_type' => 'tenant_data_retention_policy',
                'aggregate_id' => $policyId,
                'before' => ['status' => 'pending_approval'],
                'after' => ['status' => 'active', 'approval_evidence_checksum' => $approvalChecksum],
                'occurred_at' => now(),
            ]);

            return DB::table('tenant_data_retention_policies')->where('id', $policyId)->first();
        }, attempts: 3);
    }
}
