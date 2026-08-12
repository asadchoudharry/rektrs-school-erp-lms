<?php

namespace App\Domain\PlatformBilling\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\PlatformBilling\Support\BillingEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RequestSubscriptionChange
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /**
     * @return array{change:object,replayed:bool}
     */
    public function handle(User $actor, string $subscriptionId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.billing.subscriptions.request');

        return DB::transaction(function () use ($actor, $subscriptionId, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $subscription = DB::table('subscriptions')
                ->where('tenant_id', $tenantId)
                ->where('id', $subscriptionId)
                ->lockForUpdate()
                ->first();
            abort_unless($subscription, 404);

            if (! in_array($subscription->status, ['trialing', 'active', 'past_due'], true)) {
                throw ValidationException::withMessages([
                    'subscription' => 'Only a trialing, active or past-due subscription can change plan.',
                ]);
            }
            if ((int) $subscription->version !== (int) $input['expected_subscription_version']) {
                throw ValidationException::withMessages([
                    'expected_subscription_version' => 'Subscription version is stale.',
                ]);
            }

            $targetVersion = DB::table('plan_versions')
                ->where('id', $input['to_plan_version_id'])
                ->where('status', 'published')
                ->first();
            abort_unless($targetVersion, 404);

            $tenant = DB::table('tenants')->where('id', $tenantId)->first();
            if ($targetVersion->currency !== $tenant->currency) {
                throw ValidationException::withMessages([
                    'to_plan_version_id' => 'Plan-version currency must match the tenant billing currency.',
                ]);
            }

            $currentVersion = DB::table('plan_versions')
                ->where('plan_id', $subscription->plan_id)
                ->where('billing_cycle', $subscription->cycle)
                ->where('status', 'published')
                ->first();
            $prorationDelta = $input['effective_timing'] === 'next_cycle'
                ? 0
                : (int) $targetVersion->price_minor - (int) ($currentVersion->price_minor ?? 0);
            $effectiveAt = $input['effective_timing'] === 'immediate'
                ? now()
                : now()->addMonthNoOverflow();
            $checksum = BillingEvidence::checksum([
                'tenant_id' => $tenantId,
                'subscription_id' => $subscriptionId,
                'from_plan_id' => $subscription->plan_id,
                'to_plan_version_id' => $targetVersion->id,
                'effective_timing' => $input['effective_timing'],
                'expected_subscription_version' => $input['expected_subscription_version'],
                'proration_delta_minor' => $prorationDelta,
                'currency' => $tenant->currency,
            ]);
            $existing = DB::table('subscription_change_requests')
                ->where('tenant_id', $tenantId)
                ->where('request_key', $input['request_key'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ($existing->request_checksum !== $checksum) {
                    throw ValidationException::withMessages([
                        'request_key' => 'Subscription request key was replayed with different content.',
                    ]);
                }

                return ['change' => $existing, 'replayed' => true];
            }

            $id = (string) Str::uuid7();
            DB::table('subscription_change_requests')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'subscription_id' => $subscriptionId,
                'from_plan_id' => $subscription->plan_id,
                'to_plan_id' => $targetVersion->plan_id,
                'to_plan_version_id' => $targetVersion->id,
                'request_key' => $input['request_key'],
                'status' => 'pending_approval',
                'effective_timing' => $input['effective_timing'],
                'expected_subscription_version' => $input['expected_subscription_version'],
                'proration_delta_minor' => $prorationDelta,
                'currency' => $tenant->currency,
                'requested_by_hash' => BillingEvidence::actorHash($actor),
                'request_checksum' => $checksum,
                'effective_at' => $effectiveAt,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.billing.subscription_change.requested',
                'aggregate_type' => 'subscription_change_request',
                'aggregate_id' => $id,
                'after' => [
                    'status' => 'pending_approval',
                    'request_checksum' => $checksum,
                    'proration_delta_minor' => $prorationDelta,
                ],
                'occurred_at' => now(),
            ]);

            return [
                'change' => DB::table('subscription_change_requests')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
