<?php

namespace App\Domain\Entitlements\Actions;

use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\ControlPlane\Models\Plan;
use App\Domain\Entitlements\Support\EntitlementEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ApproveEntitlementPolicyVersion
{
    public function handle(User $actor, string $versionId, string $approvalChecksum): object
    {
        Gate::forUser($actor)->authorize('platform.entitlements.policies.approve');

        return DB::transaction(function () use ($actor, $versionId, $approvalChecksum): object {
            $version = DB::table('entitlement_policy_versions')->where('id', $versionId)->lockForUpdate()->first();
            abort_unless($version, 404);
            $actorHash = EntitlementEvidence::actorHash($actor);

            if ($version->requested_by_hash === $actorHash) {
                throw ValidationException::withMessages([
                    'approval' => 'Entitlement policy request and approval require different actors.',
                ]);
            }
            if ($version->status === 'published') {
                return $version;
            }
            if ($version->status !== 'draft') {
                throw ValidationException::withMessages(['status' => 'Only a draft entitlement policy can publish.']);
            }

            DB::table('entitlement_policy_versions')
                ->where('plan_id', $version->plan_id)
                ->where('status', 'published')
                ->update(['status' => 'retired', 'updated_at' => now()]);
            DB::table('entitlement_policy_versions')->where('id', $versionId)->update([
                'status' => 'published',
                'approved_by_hash' => $actorHash,
                'approval_evidence_checksum' => $approvalChecksum,
                'approved_at' => now(),
                'effective_at' => $version->effective_at ?? now(),
                'updated_at' => now(),
            ]);

            $features = json_decode((string) $version->features, true, flags: JSON_THROW_ON_ERROR);
            Plan::query()->whereKey($version->plan_id)->update([
                'features' => array_values(array_map(fn (array $feature): string => $feature['feature_key'], $features)),
                'limits' => json_decode((string) $version->quota_limits, true, flags: JSON_THROW_ON_ERROR),
            ]);

            AuditEvent::query()->create([
                'actor_id' => $actor->getKey(),
                'action' => 'platform.entitlements.policy.published',
                'aggregate_type' => 'entitlement_policy_version',
                'aggregate_id' => $versionId,
                'after' => [
                    'content_checksum' => $version->content_checksum,
                    'approval_evidence_checksum' => $approvalChecksum,
                ],
                'occurred_at' => now(),
            ]);

            return DB::table('entitlement_policy_versions')->where('id', $versionId)->first();
        }, attempts: 3);
    }
}
