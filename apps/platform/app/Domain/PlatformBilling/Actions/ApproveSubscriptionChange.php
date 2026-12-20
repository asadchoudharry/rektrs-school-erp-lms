<?php

namespace App\Domain\PlatformBilling\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\PlatformBilling\Support\BillingEvidence;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ApproveSubscriptionChange
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function handle(User $actor, string $changeId, string $approvalEvidenceChecksum): object
    {
        Gate::forUser($actor)->authorize('platform.billing.subscriptions.approve');

        return DB::transaction(function () use ($actor, $changeId, $approvalEvidenceChecksum): object {
            $tenantId = $this->tenantContext->tenantId();
            $change = DB::table('subscription_change_requests')
                ->where('tenant_id', $tenantId)
                ->where('id', $changeId)
                ->lockForUpdate()
                ->first();
            if ($change === null) {
                abort(404);
            }

            $actorHash = BillingEvidence::actorHash($actor);
            if ($change->requested_by_hash === $actorHash) {
                throw ValidationException::withMessages([
                    'approval' => 'Subscription change request and approval require different actors.',
                ]);
            }
            if (in_array($change->status, ['applied', 'scheduled'], true)) {
                return $change;
            }
            if ($change->status !== 'pending_approval') {
                throw ValidationException::withMessages([
                    'status' => 'Only a pending subscription change can be approved.',
                ]);
            }

            $subscription = DB::table('subscriptions')
                ->where('tenant_id', $tenantId)
                ->where('id', $change->subscription_id)
                ->lockForUpdate()
                ->first();
            if ($subscription === null) {
                abort(404);
            }
            if ((int) $subscription->version !== (int) $change->expected_subscription_version) {
                throw ValidationException::withMessages([
                    'expected_subscription_version' => 'Subscription changed after this request was prepared.',
                ]);
            }

            $targetVersion = DB::table('plan_versions')->where('id', $change->to_plan_version_id)->first();
            if ($targetVersion === null || $targetVersion->status !== 'published') {
                abort(422, 'The target plan version is no longer published.');
            }
            if (
                $targetVersion->billing_cycle !== $subscription->cycle
                || $targetVersion->currency !== $change->currency
            ) {
                throw ValidationException::withMessages([
                    'plan_version' => 'Target plan cycle and currency no longer match the subscription.',
                ]);
            }

            if (
                $change->proration_period_starts_at === null
                || $change->proration_period_ends_at === null
                || $change->proration_calculated_at === null
            ) {
                throw ValidationException::withMessages([
                    'proration' => 'This subscription change has no verifiable billing-period proration evidence; submit a new request.',
                ]);
            }

            $periodEndsAt = CarbonImmutable::parse((string) $change->proration_period_ends_at);
            $effectiveAt = CarbonImmutable::parse((string) $change->effective_at);
            $now = CarbonImmutable::now();
            if (
                ($change->effective_timing === 'immediate' && $now >= $periodEndsAt)
                || ($change->effective_timing === 'next_cycle' && $now >= $effectiveAt)
            ) {
                throw ValidationException::withMessages([
                    'proration' => 'The quoted billing period has ended. Submit a new subscription change request.',
                ]);
            }

            if (
                $targetVersion->effective_at === null
                || CarbonImmutable::parse((string) $targetVersion->effective_at) > $effectiveAt
            ) {
                throw ValidationException::withMessages([
                    'plan_version' => 'Target plan version is not effective by the approved change date.',
                ]);
            }

            $immediate = $change->effective_timing === 'immediate';

            DB::table('subscriptions')->where('id', $subscription->id)->update([
                'plan_id' => $immediate ? $change->to_plan_id : $subscription->plan_id,
                'pending_plan_id' => $immediate ? null : $change->to_plan_id,
                'change_effective_at' => $immediate ? null : $change->effective_at,
                'version' => (int) $subscription->version + 1,
                'updated_at' => now(),
            ]);

            if ($immediate) {
                DB::table('tenants')->where('id', $tenantId)->update([
                    'plan_id' => $change->to_plan_id,
                    'updated_at' => now(),
                ]);
                DB::table('feature_entitlements')
                    ->where('tenant_id', $tenantId)
                    ->where('source', 'plan')
                    ->delete();
                $entitlements = json_decode((string) $targetVersion->entitlements, true, flags: JSON_THROW_ON_ERROR);
                $limits = json_decode((string) $targetVersion->limits, true, flags: JSON_THROW_ON_ERROR);
                foreach ($entitlements as $featureKey) {
                    DB::table('feature_entitlements')->insert([
                        'id' => (string) Str::uuid7(),
                        'tenant_id' => $tenantId,
                        'feature_key' => $featureKey,
                        'enabled' => true,
                        'source' => 'plan',
                        'limits' => json_encode($limits[$featureKey] ?? null, JSON_THROW_ON_ERROR),
                        'metadata' => json_encode([
                            'plan_version_id' => $targetVersion->id,
                            'content_checksum' => $targetVersion->content_checksum,
                        ], JSON_THROW_ON_ERROR),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            DB::table('subscription_change_requests')->where('id', $changeId)->update([
                'status' => $immediate ? 'applied' : 'scheduled',
                'approved_by_hash' => $actorHash,
                'approval_evidence_checksum' => $approvalEvidenceChecksum,
                'approved_at' => now(),
                'applied_at' => $immediate ? now() : null,
                'updated_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => $immediate
                    ? 'platform.billing.subscription_change.applied'
                    : 'platform.billing.subscription_change.scheduled',
                'aggregate_type' => 'subscription',
                'aggregate_id' => $subscription->id,
                'before' => ['plan_id' => $change->from_plan_id, 'version' => $subscription->version],
                'after' => [
                    'plan_id' => $change->to_plan_id,
                    'version' => (int) $subscription->version + 1,
                    'approval_evidence_checksum' => $approvalEvidenceChecksum,
                ],
                'occurred_at' => now(),
            ]);

            return DB::table('subscription_change_requests')->where('id', $changeId)->firstOrFail();
        }, attempts: 3);
    }
}
