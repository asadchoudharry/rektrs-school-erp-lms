<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\Plan;
use App\Domain\PlatformBilling\Actions\ApproveSubscriptionChange;
use App\Domain\PlatformBilling\Actions\RequestSubscriptionChange;
use App\Domain\PlatformBilling\Support\SubscriptionProrationCalculator;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

uses(RefreshDatabase::class);

afterEach(function (): void {
    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
});

/** @return array<string, mixed> */
function platformSubscriptionProrationFixture(
    string $label,
    string $cycle = 'month',
    string $anchor = '2026-12-01 00:00:00+00:00',
    int $currentPrice = 10000,
    int $targetPrice = 20000,
): array {
    $runtime = runtimeTenantContext('platform-subscription-proration-'.$label);
    $tenantId = $runtime['tenant_id'];
    $currentPlanId = (string) DB::table('tenants')->where('id', $tenantId)->value('plan_id');
    $targetPlan = Plan::query()->create([
        'code' => 'proration-target-'.strtolower($label),
        'name' => 'Proration Target '.$label,
        'billing_intervals' => [],
        'features' => ['sis.students', 'finance.fees'],
        'limits' => [],
        'is_active' => true,
    ]);

    $requester = User::query()->create([
        'name' => 'Platform Finance Requester',
        'email' => 'platform-proration-requester-'.Str::lower((string) Str::uuid()).'@example.com',
        'password' => 'fixture-password-not-a-secret',
        'platform_role' => 'platform_finance_admin',
        'email_verified_at' => now(),
        'platform_mfa_verified_at' => now(),
    ]);
    $approver = User::query()->create([
        'name' => 'Platform Super Approver',
        'email' => 'platform-proration-approver-'.Str::lower((string) Str::uuid()).'@example.com',
        'password' => 'fixture-password-not-a-secret',
        'platform_role' => 'platform_super_admin',
        'email_verified_at' => now(),
        'platform_mfa_verified_at' => now(),
    ]);

    $currentVersionId = (string) Str::uuid7();
    $targetVersionId = (string) Str::uuid7();
    $anchorDate = CarbonImmutable::parse($anchor);
    $effectiveAt = $anchorDate->subYear()->toIso8601String();
    $now = now();

    DB::table('plan_versions')->insert([
        [
            'id' => $currentVersionId,
            'plan_id' => $currentPlanId,
            'version_key' => 'proration-current-'.$label,
            'version' => 1,
            'status' => 'published',
            'currency' => 'PKR',
            'billing_cycle' => $cycle,
            'price_minor' => $currentPrice,
            'tax_behavior' => 'exclusive',
            'entitlements' => json_encode(['sis.students'], JSON_THROW_ON_ERROR),
            'limits' => json_encode([], JSON_THROW_ON_ERROR),
            'requested_by_hash' => hash('sha256', 'current-requester-'.$label),
            'approved_by_hash' => hash('sha256', 'current-approver-'.$label),
            'content_checksum' => hash('sha256', 'current-content-'.$label),
            'approval_evidence_checksum' => hash('sha256', 'current-approval-'.$label),
            'effective_at' => $effectiveAt,
            'approved_at' => $effectiveAt,
            'created_at' => $now,
            'updated_at' => $now,
        ],
        [
            'id' => $targetVersionId,
            'plan_id' => $targetPlan->getKey(),
            'version_key' => 'proration-target-'.$label,
            'version' => 1,
            'status' => 'published',
            'currency' => 'PKR',
            'billing_cycle' => $cycle,
            'price_minor' => $targetPrice,
            'tax_behavior' => 'exclusive',
            'entitlements' => json_encode(['sis.students', 'lms.courses'], JSON_THROW_ON_ERROR),
            'limits' => json_encode([], JSON_THROW_ON_ERROR),
            'requested_by_hash' => hash('sha256', 'target-requester-'.$label),
            'approved_by_hash' => hash('sha256', 'target-approver-'.$label),
            'content_checksum' => hash('sha256', 'target-content-'.$label),
            'approval_evidence_checksum' => hash('sha256', 'target-approval-'.$label),
            'effective_at' => $effectiveAt,
            'approved_at' => $effectiveAt,
            'created_at' => $now,
            'updated_at' => $now,
        ],
    ]);

    $subscriptionId = (string) Str::uuid7();
    DB::table('subscriptions')->insert([
        'id' => $subscriptionId,
        'tenant_id' => $tenantId,
        'plan_id' => $currentPlanId,
        'status' => 'active',
        'cycle' => $cycle,
        'seats' => 25,
        'version' => 1,
        'billing_anchor_at' => $anchorDate,
        'created_at' => $anchorDate,
        'updated_at' => $now,
    ]);

    app(TenantContext::class)->initialize(
        tenantId: $tenantId,
        institutionId: $runtime['institution_id'],
        campusId: $runtime['campus_id'],
    );

    return [
        ...$runtime,
        'tenant_id' => $tenantId,
        'subscription_id' => $subscriptionId,
        'current_plan_id' => $currentPlanId,
        'current_version_id' => $currentVersionId,
        'target_plan_id' => (string) $targetPlan->getKey(),
        'target_version_id' => $targetVersionId,
        'requester' => $requester,
        'approver' => $approver,
    ];
}

function setPlatformProrationTime(string $at): void
{
    $time = CarbonImmutable::parse($at);
    Carbon::setTestNow($time);
    CarbonImmutable::setTestNow($time);
}

function platformProrationInput(array $fixture, string $key, string $timing = 'immediate'): array
{
    return [
        'request_key' => $key,
        'to_plan_version_id' => $fixture['target_version_id'],
        'expected_subscription_version' => 1,
        'effective_timing' => $timing,
    ];
}

it('calculates monthly upgrade proration with integer minor units and half-up rounding', function (): void {
    $runtime = platformSubscriptionProrationFixture('monthly-upgrade');
    setPlatformProrationTime('2026-12-11 00:00:00+00:00');

    $result = app(RequestSubscriptionChange::class)->handle(
        $runtime['requester'],
        $runtime['subscription_id'],
        platformProrationInput($runtime, 'platform-proration-monthly-upgrade-0001'),
    );

    expect($result['replayed'])->toBeFalse()
        ->and((int) $result['change']->proration_delta_minor)->toBe(6774)
        ->and($result['change']->proration_period_starts_at)->toContain('2026-12-01')
        ->and($result['change']->proration_period_ends_at)->toContain('2027-01-01')
        ->and($result['change']->proration_anchor_source)->toBe('billing_anchor')
        ->and($result['change']->request_intent_checksum)->toMatch('/^[a-f0-9]{64}$/');
});

it('calculates yearly leap-year proration and signed downgrade credits', function (): void {
    $runtime = platformSubscriptionProrationFixture(
        'yearly-leap',
        cycle: 'year',
        anchor: '2024-01-01 00:00:00+00:00',
        currentPrice: 20000,
        targetPrice: 10001,
    );
    setPlatformProrationTime('2024-07-02 00:00:00+00:00');

    $result = app(RequestSubscriptionChange::class)->handle(
        $runtime['requester'],
        $runtime['subscription_id'],
        platformProrationInput($runtime, 'platform-proration-yearly-downgrade-0001'),
    );

    expect((int) $result['change']->proration_delta_minor)->toBe(-5000)
        ->and($result['change']->proration_period_starts_at)->toContain('2024-01-01')
        ->and($result['change']->proration_period_ends_at)->toContain('2025-01-01');
});

it('schedules next-cycle changes at the real billing boundary with no immediate proration', function (): void {
    $runtime = platformSubscriptionProrationFixture('next-cycle-boundary');
    setPlatformProrationTime('2026-12-11 00:00:00+00:00');

    $result = app(RequestSubscriptionChange::class)->handle(
        $runtime['requester'],
        $runtime['subscription_id'],
        platformProrationInput($runtime, 'platform-proration-next-cycle-0001', 'next_cycle'),
    );

    expect((int) $result['change']->proration_delta_minor)->toBe(0)
        ->and($result['change']->effective_at)->toContain('2027-01-01')
        ->and($result['change']->proration_period_ends_at)->toContain('2027-01-01');
});

it('replays the same subscription request key after time passes without changing its quoted proration', function (): void {
    $runtime = platformSubscriptionProrationFixture('stable-replay');
    setPlatformProrationTime('2026-12-11 00:00:00+00:00');
    $input = platformProrationInput($runtime, 'platform-proration-stable-replay-0001');
    $action = app(RequestSubscriptionChange::class);

    $first = $action->handle($runtime['requester'], $runtime['subscription_id'], $input);
    setPlatformProrationTime('2026-12-20 00:00:00+00:00');
    $second = $action->handle($runtime['requester'], $runtime['subscription_id'], $input);

    expect($first['replayed'])->toBeFalse()
        ->and($second['replayed'])->toBeTrue()
        ->and($second['change']->id)->toBe($first['change']->id)
        ->and($second['change']->proration_delta_minor)->toBe($first['change']->proration_delta_minor)
        ->and(DB::table('subscription_change_requests')->count())->toBe(1);
});

it('rejects a changed request key payload instead of reusing the prior proration quote', function (): void {
    $runtime = platformSubscriptionProrationFixture('request-key-drift');
    setPlatformProrationTime('2026-12-11 00:00:00+00:00');
    $action = app(RequestSubscriptionChange::class);
    $key = 'platform-proration-request-drift-0001';

    $action->handle(
        $runtime['requester'],
        $runtime['subscription_id'],
        platformProrationInput($runtime, $key),
    );

    expect(fn () => $action->handle(
        $runtime['requester'],
        $runtime['subscription_id'],
        platformProrationInput($runtime, $key, 'next_cycle'),
    ))->toThrow(ValidationException::class, 'Subscription request key was replayed with different or unverifiable content.');

    expect(DB::table('subscription_change_requests')->count())->toBe(1);
});

it('rejects approval after the quoted billing period expires', function (): void {
    $runtime = platformSubscriptionProrationFixture('stale-approval');
    setPlatformProrationTime('2026-12-31 23:59:59+00:00');
    $result = app(RequestSubscriptionChange::class)->handle(
        $runtime['requester'],
        $runtime['subscription_id'],
        platformProrationInput($runtime, 'platform-proration-stale-approval-0001'),
    );

    setPlatformProrationTime('2027-01-01 00:00:00+00:00');
    expect(fn () => app(ApproveSubscriptionChange::class)->handle(
        $runtime['approver'],
        $result['change']->id,
        hash('sha256', 'approval-evidence'),
    ))->toThrow(ValidationException::class, 'The quoted billing period has ended. Submit a new subscription change request.');

    expect(DB::table('subscription_change_requests')->where('id', $result['change']->id)->value('status'))
        ->toBe('pending_approval')
        ->and(DB::table('subscriptions')->where('id', $runtime['subscription_id'])->value('version'))->toBe(1);
});

it('rejects subscription cycle changes that cannot be represented by the current subscription contract', function (): void {
    $runtime = platformSubscriptionProrationFixture('cycle-mismatch');
    DB::table('plan_versions')->where('id', $runtime['target_version_id'])->update(['billing_cycle' => 'year']);
    setPlatformProrationTime('2026-12-11 00:00:00+00:00');

    expect(fn () => app(RequestSubscriptionChange::class)->handle(
        $runtime['requester'],
        $runtime['subscription_id'],
        platformProrationInput($runtime, 'platform-proration-cycle-mismatch-0001'),
    ))->toThrow(ValidationException::class, 'A subscription change must preserve its current billing cycle.');

    expect(DB::table('subscription_change_requests')->count())->toBe(0);
});

it('uses the anchor-relative month end without cumulative February drift', function (): void {
    $calculator = app(SubscriptionProrationCalculator::class);
    $result = $calculator->calculate(
        fromPriceMinor: 10000,
        toPriceMinor: 20000,
        cycle: 'month',
        anchor: CarbonImmutable::parse('2026-01-31 00:00:00+00:00'),
        at: CarbonImmutable::parse('2026-03-15 00:00:00+00:00'),
    );

    expect($result['period_starts_at']->toDateString())->toBe('2026-02-28')
        ->and($result['period_ends_at']->toDateString())->toBe('2026-03-31');
});

it('rounds a one-minor-unit downgrade symmetrically without floating point', function (): void {
    $calculator = app(SubscriptionProrationCalculator::class);
    $result = $calculator->calculate(
        fromPriceMinor: 10001,
        toPriceMinor: 10000,
        cycle: 'month',
        anchor: CarbonImmutable::parse('2026-12-01 00:00:00+00:00'),
        at: CarbonImmutable::parse('2026-12-16 12:00:00+00:00'),
    );

    expect($result['delta_minor'])->toBe(-1);
});

it('allows only one pending or scheduled change per subscription', function (): void {
    $runtime = platformSubscriptionProrationFixture('one-pending-change');
    setPlatformProrationTime('2026-12-11 00:00:00+00:00');
    $action = app(RequestSubscriptionChange::class);

    $action->handle(
        $runtime['requester'],
        $runtime['subscription_id'],
        platformProrationInput($runtime, 'platform-proration-pending-0001'),
    );

    expect(fn () => $action->handle(
        $runtime['requester'],
        $runtime['subscription_id'],
        platformProrationInput($runtime, 'platform-proration-pending-0002'),
    ))->toThrow(
        ValidationException::class,
        'A subscription change is already pending approval or scheduled for the next billing cycle.',
    );

    expect(DB::table('subscription_change_requests')->count())->toBe(1);
});

it('binds an exact subscription request replay to its original requester', function (): void {
    $runtime = platformSubscriptionProrationFixture('requester-bound-replay');
    setPlatformProrationTime('2026-12-11 00:00:00+00:00');
    $input = platformProrationInput($runtime, 'platform-proration-requester-bound-0001');
    $action = app(RequestSubscriptionChange::class);

    $action->handle($runtime['requester'], $runtime['subscription_id'], $input);

    expect(fn () => $action->handle($runtime['approver'], $runtime['subscription_id'], $input))
        ->toThrow(
            ValidationException::class,
            'Subscription request key was replayed with different or unverifiable content.',
        );

    expect(DB::table('subscription_change_requests')->count())->toBe(1);
});

it('uses the currently effective retired price when a newer published version is future-dated', function (): void {
    $runtime = platformSubscriptionProrationFixture('current-published-price');
    DB::table('plan_versions')
        ->where('id', $runtime['current_version_id'])
        ->update(['status' => 'retired']);
    DB::table('plan_versions')->insert([
        'id' => (string) Str::uuid7(),
        'plan_id' => $runtime['current_plan_id'],
        'version_key' => 'proration-mid-period-price-version',
        'version' => 2,
        'status' => 'published',
        'currency' => 'PKR',
        'billing_cycle' => 'month',
        'price_minor' => 30000,
        'tax_behavior' => 'exclusive',
        'entitlements' => json_encode(['sis.students'], JSON_THROW_ON_ERROR),
        'limits' => json_encode([], JSON_THROW_ON_ERROR),
        'requested_by_hash' => hash('sha256', 'mid-period-requester'),
        'approved_by_hash' => hash('sha256', 'mid-period-approver'),
        'content_checksum' => hash('sha256', 'mid-period-content'),
        'approval_evidence_checksum' => hash('sha256', 'mid-period-approval'),
        'effective_at' => '2026-12-16 00:00:00+00:00',
        'approved_at' => '2026-12-06 00:00:00+00:00',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    setPlatformProrationTime('2026-12-11 00:00:00+00:00');

    $result = app(RequestSubscriptionChange::class)->handle(
        $runtime['requester'],
        $runtime['subscription_id'],
        platformProrationInput($runtime, 'platform-proration-period-start-price-0001'),
    );

    expect((int) $result['change']->proration_delta_minor)->toBe(6774)
        ->and($result['change']->proration_period_starts_at)->toContain('2026-12-01');
});

it('returns not found for missing subscription change references without creating billing records', function (): void {
    $runtime = platformSubscriptionProrationFixture('missing-reference');
    setPlatformProrationTime('2026-12-11 00:00:00+00:00');

    $missingId = (string) Str::uuid7();
    $request = app(RequestSubscriptionChange::class);
    $input = platformProrationInput($runtime, 'platform-proration-missing-reference-0001');

    expect(fn () => $request->handle(
        $runtime['requester'],
        $missingId,
        $input,
    ))->toThrow(NotFoundHttpException::class);

    expect(fn () => $request->handle(
        $runtime['requester'],
        $runtime['subscription_id'],
        [...$input, 'to_plan_version_id' => $missingId],
    ))->toThrow(NotFoundHttpException::class);

    expect(fn () => app(ApproveSubscriptionChange::class)->handle(
        $runtime['approver'],
        $missingId,
        hash('sha256', 'missing-reference-approval-fixture'),
    ))->toThrow(NotFoundHttpException::class);

    expect(DB::table('subscription_change_requests')->count())->toBe(0)
        ->and((int) DB::table('subscriptions')->where('id', $runtime['subscription_id'])->value('version'))->toBe(1);
});
