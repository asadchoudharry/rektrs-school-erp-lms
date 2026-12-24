<?php

namespace App\Domain\PlatformBilling\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\PlatformBilling\Support\BillingEvidence;
use App\Domain\PlatformBilling\Support\SubscriptionProrationCalculator;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use stdClass;

final class RequestSubscriptionChange
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly SubscriptionProrationCalculator $prorationCalculator,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{change:stdClass,replayed:bool}
     */
    public function handle(User $actor, string $subscriptionId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.billing.subscriptions.request');

        return DB::transaction(function () use ($actor, $subscriptionId, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $requestKey = trim((string) $input['request_key']);
            $intentChecksum = BillingEvidence::checksum([
                'tenant_id' => $tenantId,
                'subscription_id' => $subscriptionId,
                'requested_by_hash' => BillingEvidence::actorHash($actor),
                'request_key' => $requestKey,
                'to_plan_version_id' => (string) $input['to_plan_version_id'],
                'expected_subscription_version' => (int) $input['expected_subscription_version'],
                'effective_timing' => (string) $input['effective_timing'],
            ]);

            // The key can be absent, so serialize before reading/inserting it.
            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                ['platform-subscription-change:'.$tenantId.':'.hash('sha256', $requestKey)],
            );

            $existing = DB::table('subscription_change_requests')
                ->where('tenant_id', $tenantId)
                ->where('request_key', $requestKey)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                if (
                    is_string($existing->request_intent_checksum ?? null)
                    && hash_equals($existing->request_intent_checksum, $intentChecksum)
                    && is_string($existing->requested_by_hash ?? null)
                    && hash_equals($existing->requested_by_hash, BillingEvidence::actorHash($actor))
                ) {
                    return ['change' => $existing, 'replayed' => true];
                }

                // Old rows did not persist the stable intent checksum. Preserve
                // only a legacy replay whose original checksum can be rebuilt.
                if ($this->matchesLegacyReplay($existing, $tenantId, $subscriptionId, $actor, $input)) {
                    return ['change' => $existing, 'replayed' => true];
                }

                throw ValidationException::withMessages([
                    'request_key' => 'Subscription request key was replayed with different or unverifiable content.',
                ]);
            }

            $subscription = DB::table('subscriptions')
                ->where('tenant_id', $tenantId)
                ->where('id', $subscriptionId)
                ->lockForUpdate()
                ->first();
            if ($subscription === null) {
                abort(404);
            }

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

            $pendingChange = DB::table('subscription_change_requests')
                ->where('tenant_id', $tenantId)
                ->where('subscription_id', $subscriptionId)
                ->whereIn('status', ['pending_approval', 'scheduled'])
                ->orderBy('created_at')
                ->lockForUpdate()
                ->first();
            if ($pendingChange !== null) {
                throw ValidationException::withMessages([
                    'subscription' => 'A subscription change is already pending approval or scheduled for the next billing cycle.',
                ]);
            }

            $targetVersion = DB::table('plan_versions')
                ->where('id', $input['to_plan_version_id'])
                ->where('status', 'published')
                ->lockForUpdate()
                ->first();
            if ($targetVersion === null) {
                abort(404);
            }

            $tenant = DB::table('tenants')->where('id', $tenantId)->firstOrFail();
            if ($targetVersion->currency !== $tenant->currency) {
                throw ValidationException::withMessages([
                    'to_plan_version_id' => 'Plan-version currency must match the tenant billing currency.',
                ]);
            }
            if ($targetVersion->billing_cycle !== $subscription->cycle) {
                throw ValidationException::withMessages([
                    'to_plan_version_id' => 'A subscription change must preserve its current billing cycle.',
                ]);
            }

            $calculatedAt = CarbonImmutable::now();
            $anchorSource = is_string($subscription->billing_anchor_at)
                && $subscription->billing_anchor_at !== ''
                    ? 'billing_anchor'
                    : 'created_at';
            $anchorValue = $anchorSource === 'billing_anchor'
                ? $subscription->billing_anchor_at
                : $subscription->created_at;

            if (! is_string($anchorValue) || $anchorValue === '') {
                throw ValidationException::withMessages([
                    'subscription' => 'A billing anchor is required before a subscription plan can be changed.',
                ]);
            }

            $anchor = CarbonImmutable::parse($anchorValue);
            $currentVersion = DB::table('plan_versions')
                ->where('plan_id', $subscription->plan_id)
                ->where('billing_cycle', $subscription->cycle)
                ->whereIn('status', ['published', 'retired'])
                ->where(function ($query) use ($calculatedAt): void {
                    $query->whereNull('effective_at')
                        ->orWhere('effective_at', '<=', $calculatedAt);
                })
                ->orderByRaw('effective_at DESC NULLS LAST')
                ->orderByDesc('version')
                ->lockForUpdate()
                ->first();

            if ($currentVersion === null) {
                throw ValidationException::withMessages([
                    'subscription' => 'The current published plan price for this billing period is unavailable; subscription proration cannot be calculated.',
                ]);
            }
            if ($currentVersion->currency !== $tenant->currency) {
                throw ValidationException::withMessages([
                    'subscription' => 'Current plan currency does not match the tenant billing currency.',
                ]);
            }

            try {
                $proration = $this->prorationCalculator->calculate(
                    fromPriceMinor: $this->priceMinor($currentVersion->price_minor),
                    toPriceMinor: $this->priceMinor($targetVersion->price_minor),
                    cycle: (string) $subscription->cycle,
                    anchor: $anchor,
                    at: $calculatedAt,
                );
            } catch (InvalidArgumentException $exception) {
                throw ValidationException::withMessages(['subscription' => $exception->getMessage()]);
            }

            $immediate = $input['effective_timing'] === 'immediate';
            $effectiveAt = $immediate ? $calculatedAt : $proration['period_ends_at'];
            if (
                $targetVersion->effective_at === null
                || CarbonImmutable::parse((string) $targetVersion->effective_at) > $effectiveAt
            ) {
                throw ValidationException::withMessages([
                    'to_plan_version_id' => 'Target plan version is not effective by the requested subscription-change date.',
                ]);
            }

            $prorationDelta = $immediate ? $proration['delta_minor'] : 0;
            $prorationEvidence = [
                'tenant_id' => $tenantId,
                'subscription_id' => $subscriptionId,
                'from_plan_version_id' => $currentVersion->id,
                'to_plan_version_id' => $targetVersion->id,
                'from_price_minor' => (int) $currentVersion->price_minor,
                'to_price_minor' => (int) $targetVersion->price_minor,
                'currency' => $tenant->currency,
                'billing_cycle' => $subscription->cycle,
                'anchor_source' => $anchorSource,
                'billing_anchor_at' => CarbonImmutable::parse($anchorValue)->toIso8601String(),
                'period_starts_at' => $proration['period_starts_at']->toIso8601String(),
                'period_ends_at' => $proration['period_ends_at']->toIso8601String(),
                'calculated_at' => $calculatedAt->toIso8601String(),
                'remaining_seconds' => $proration['remaining_seconds'],
                'total_seconds' => $proration['total_seconds'],
                'proration_delta_minor' => $prorationDelta,
                'effective_timing' => $input['effective_timing'],
            ];
            $prorationEvidenceChecksum = BillingEvidence::checksum($prorationEvidence);
            $requestChecksum = BillingEvidence::checksum([
                'intent_checksum' => $intentChecksum,
                'proration_evidence_checksum' => $prorationEvidenceChecksum,
            ]);

            $id = (string) Str::uuid7();
            DB::table('subscription_change_requests')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'subscription_id' => $subscriptionId,
                'from_plan_id' => $subscription->plan_id,
                'to_plan_id' => $targetVersion->plan_id,
                'to_plan_version_id' => $targetVersion->id,
                'request_key' => $requestKey,
                'status' => 'pending_approval',
                'effective_timing' => $input['effective_timing'],
                'expected_subscription_version' => $input['expected_subscription_version'],
                'proration_delta_minor' => $prorationDelta,
                'currency' => $tenant->currency,
                'requested_by_hash' => BillingEvidence::actorHash($actor),
                'request_checksum' => $requestChecksum,
                'request_intent_checksum' => $intentChecksum,
                'proration_period_starts_at' => $proration['period_starts_at'],
                'proration_period_ends_at' => $proration['period_ends_at'],
                'proration_calculated_at' => $calculatedAt,
                'proration_anchor_source' => $anchorSource,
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
                    'request_checksum' => $requestChecksum,
                    'request_intent_checksum' => $intentChecksum,
                    'proration_evidence_checksum' => $prorationEvidenceChecksum,
                    'proration_delta_minor' => $prorationDelta,
                    'proration_period_starts_at' => $prorationEvidence['period_starts_at'],
                    'proration_period_ends_at' => $prorationEvidence['period_ends_at'],
                    'effective_at' => $effectiveAt->toIso8601String(),
                ],
                'occurred_at' => now(),
            ]);

            return [
                'change' => DB::table('subscription_change_requests')->where('id', $id)->firstOrFail(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }

    private function priceMinor(mixed $value): int
    {
        $price = filter_var((string) $value, FILTER_VALIDATE_INT);
        if ($price === false || $price < 0) {
            throw ValidationException::withMessages([
                'plan_version' => 'Plan price is outside the supported integer minor-unit range.',
            ]);
        }

        return $price;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function matchesLegacyReplay(
        stdClass $existing,
        string $tenantId,
        string $subscriptionId,
        User $actor,
        array $input,
    ): bool {
        if (
            (string) $existing->subscription_id !== $subscriptionId
            || ! is_string($existing->requested_by_hash ?? null)
            || ! hash_equals($existing->requested_by_hash, BillingEvidence::actorHash($actor))
        ) {
            return false;
        }

        $subscription = DB::table('subscriptions')
            ->where('tenant_id', $tenantId)
            ->where('id', $subscriptionId)
            ->first();
        $targetVersion = DB::table('plan_versions')
            ->where('id', $input['to_plan_version_id'])
            ->first();
        $tenant = DB::table('tenants')->where('id', $tenantId)->first();

        if ($subscription === null || $targetVersion === null || $tenant === null) {
            return false;
        }

        $currentVersion = DB::table('plan_versions')
            ->where('plan_id', $existing->from_plan_id)
            ->where('billing_cycle', $subscription->cycle)
            ->whereIn('status', ['published', 'retired'])
            ->where(function ($query) use ($existing): void {
                $query->whereNull('effective_at')
                    ->orWhere('effective_at', '<=', $existing->created_at);
            })
            ->orderByRaw('effective_at DESC NULLS LAST')
            ->orderByDesc('version')
            ->first();

        if ($currentVersion === null) {
            return false;
        }

        $targetPrice = filter_var((string) $targetVersion->price_minor, FILTER_VALIDATE_INT);
        $currentPrice = filter_var((string) $currentVersion->price_minor, FILTER_VALIDATE_INT);
        if ($targetPrice === false || $currentPrice === false || $targetPrice < 0 || $currentPrice < 0) {
            return false;
        }

        $legacyDelta = $input['effective_timing'] === 'next_cycle'
            ? 0
            : $targetPrice - $currentPrice;
        $legacyChecksum = BillingEvidence::checksum([
            'tenant_id' => $tenantId,
            'subscription_id' => $subscriptionId,
            'from_plan_id' => $existing->from_plan_id,
            'to_plan_version_id' => $targetVersion->id,
            'effective_timing' => $input['effective_timing'],
            'expected_subscription_version' => $input['expected_subscription_version'],
            'proration_delta_minor' => $legacyDelta,
            'currency' => $tenant->currency,
        ]);

        return is_string($existing->request_checksum)
            && hash_equals($existing->request_checksum, $legacyChecksum);
    }
}
