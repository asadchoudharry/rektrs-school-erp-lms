<?php

namespace App\Domain\PlatformSecurity\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\PlatformSecurity\Support\SecurityEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ApproveSecurityPolicyVersion
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function handle(User $actor, string $versionId, string $approvalChecksum): object
    {
        Gate::forUser($actor)->authorize('platform.security.policies.approve');
        $tenantId = $this->tenantContext->tenantId();

        return DB::transaction(function () use ($actor, $tenantId, $versionId, $approvalChecksum): object {
            $version = DB::table('security_policy_versions')
                ->where('tenant_id', $tenantId)
                ->where('id', $versionId)
                ->lockForUpdate()
                ->first();
            abort_unless($version, 404);
            if ($version->status === 'approved') {
                return $version;
            }
            if ($version->status !== 'draft') {
                throw ValidationException::withMessages(['status' => 'Only a draft policy can be approved.']);
            }

            $actorHash = SecurityEvidence::actorHash($actor);
            if ($version->requested_by_hash === $actorHash) {
                throw ValidationException::withMessages([
                    'approval' => 'Security policy request and approval require different actors.',
                ]);
            }

            DB::table('security_policy_versions')->where('id', $versionId)->update([
                'status' => 'approved',
                'approved_by_hash' => $actorHash,
                'approval_evidence_checksum' => $approvalChecksum,
                'approved_at' => now(),
                'updated_at' => now(),
            ]);
            SecurityEvidence::recordReceipt(
                $tenantId,
                $actor,
                'platform.security.policy.approved',
                'security_policy_version',
                $versionId,
                ['status' => 'approved', 'approval_evidence_checksum' => $approvalChecksum],
                ['status' => 'draft'],
            );

            return DB::table('security_policy_versions')->where('id', $versionId)->first();
        }, attempts: 3);
    }
}
