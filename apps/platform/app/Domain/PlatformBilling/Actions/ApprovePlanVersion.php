<?php

namespace App\Domain\PlatformBilling\Actions;

use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\ControlPlane\Models\Plan;
use App\Domain\PlatformBilling\Support\BillingEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ApprovePlanVersion
{
    public function handle(User $actor, string $versionId, string $approvalEvidenceChecksum): object
    {
        Gate::forUser($actor)->authorize('platform.billing.plans.approve');

        return DB::transaction(function () use ($actor, $versionId, $approvalEvidenceChecksum): object {
            $version = DB::table('plan_versions')->where('id', $versionId)->lockForUpdate()->first();
            abort_unless($version, 404);

            $actorHash = BillingEvidence::actorHash($actor);
            if ($version->requested_by_hash === $actorHash) {
                throw ValidationException::withMessages([
                    'approval' => 'Plan version request and approval require different actors.',
                ]);
            }
            if ($version->status === 'published') {
                return $version;
            }
            if ($version->status !== 'draft') {
                throw ValidationException::withMessages([
                    'status' => 'Only a draft plan version can be approved.',
                ]);
            }

            DB::table('plan_versions')
                ->where('plan_id', $version->plan_id)
                ->where('status', 'published')
                ->update(['status' => 'retired', 'updated_at' => now()]);
            DB::table('plan_versions')->where('id', $versionId)->update([
                'status' => 'published',
                'approved_by_hash' => $actorHash,
                'approval_evidence_checksum' => $approvalEvidenceChecksum,
                'approved_at' => now(),
                'effective_at' => $version->effective_at ?? now(),
                'updated_at' => now(),
            ]);

            $entitlements = json_decode((string) $version->entitlements, true, flags: JSON_THROW_ON_ERROR);
            $limits = json_decode((string) $version->limits, true, flags: JSON_THROW_ON_ERROR);
            Plan::query()->whereKey($version->plan_id)->update([
                'billing_intervals' => [
                    $version->billing_cycle => [
                        'currency' => $version->currency,
                        'minor' => $version->price_minor,
                    ],
                ],
                'features' => $entitlements,
                'limits' => $limits,
            ]);

            AuditEvent::query()->create([
                'actor_id' => $actor->getKey(),
                'action' => 'platform.billing.plan_version.published',
                'aggregate_type' => 'plan_version',
                'aggregate_id' => $versionId,
                'after' => [
                    'version' => $version->version,
                    'content_checksum' => $version->content_checksum,
                    'approval_evidence_checksum' => $approvalEvidenceChecksum,
                ],
                'occurred_at' => now(),
            ]);

            return DB::table('plan_versions')->where('id', $versionId)->first();
        }, attempts: 3);
    }
}
