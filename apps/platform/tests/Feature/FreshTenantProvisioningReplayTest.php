<?php

use App\Domain\ControlPlane\Actions\ProvisionTenant;
use App\Domain\ControlPlane\Models\Plan;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function provisionReplayOperator(string $label): User
{
    return User::query()->create([
        'name' => 'Synthetic Provisioning Operator',
        'email' => $label.'@example.test',
        'password' => 'not-used-in-test',
        'platform_role' => 'platform_super_admin',
        'status' => 'active',
        'email_verified_at' => now(),
        'platform_mfa_verified_at' => now(),
    ]);
}

/** @return array<string,string> */
function provisionReplayPayload(string $label): array
{
    return [
        'legal_name' => 'Synthetic First School',
        'slug' => $label,
        'plan_code' => 'replay-'.$label,
        'data_region' => 'pk-south',
        'currency' => 'PKR',
        'locale' => 'en-PK',
        'timezone' => 'Asia/Karachi',
        'institution_name' => 'Synthetic Institution',
        'campus_name' => 'Main',
        'campus_code' => 'MAIN',
        'owner_email' => 'synthetic-owner@example.test',
    ];
}

it('replays only an exact same-actor fresh school request without duplicating school data', function (): void {
    $operator = provisionReplayOperator('provision-exact');
    $payload = provisionReplayPayload('provision-exact');
    Plan::query()->create([
        'code' => $payload['plan_code'],
        'name' => 'Synthetic Provisioning Plan',
        'billing_intervals' => [],
        'features' => [],
        'limits' => [],
        'is_active' => true,
    ]);

    $action = app(ProvisionTenant::class);
    $key = 'fresh-provision-idempotency-2026-0001';
    $created = $action->handle($operator, $payload, $key);
    $replayed = $action->handle($operator, array_reverse($payload, true), $key);

    expect($created['replayed'])->toBeFalse()
        ->and($replayed['replayed'])->toBeTrue()
        ->and($created['tenant']->getKey())->toBe($replayed['tenant']->getKey())
        ->and(DB::table('tenants')->count())->toBe(1)
        ->and(DB::table('idempotency_keys')->where('scope', 'platform.tenant.provision')->count())->toBe(1);

    app(PostgresTenantScope::class)->activate($created['tenant']->getKey());
    try {
        expect(DB::table('tenant_number_sequences')->count())->toBe(2)
            ->and(DB::table('tenant_onboarding_steps')->count())->toBe(4)
            ->and(DB::table('students')->count())->toBe(0)
            ->and(DB::table('households')->count())->toBe(0)
            ->and(DB::table('guardians')->count())->toBe(0)
            ->and(DB::table('enrollments')->count())->toBe(0);
    } finally {
        app(PostgresTenantScope::class)->clear();
    }

    foreach ([
        ['legal_name' => 'Changed School'],
        ['owner_email' => 'different-owner@example.test'],
        ['plan_code' => 'other-plan'],
        ['campus_name' => 'Different Campus'],
    ] as $change) {
        expect(fn () => $action->handle($operator, [...$payload, ...$change], $key))
            ->toThrow(ValidationException::class, 'already used with different or unverifiable details');
    }
    expect(DB::table('tenants')->count())->toBe(1)
        ->and(DB::table('idempotency_keys')->where('scope', 'platform.tenant.provision')->count())->toBe(1);
});

it('refuses to disclose another administrator school from reused or unverifiable provisioning receipts', function (): void {
    $operator = provisionReplayOperator('provision-primary');
    $other = provisionReplayOperator('provision-other');
    $payload = provisionReplayPayload('provision-isolation');
    Plan::query()->create([
        'code' => $payload['plan_code'],
        'name' => 'Synthetic Provisioning Plan',
        'billing_intervals' => [],
        'features' => [],
        'limits' => [],
        'is_active' => true,
    ]);
    $action = app(ProvisionTenant::class);
    $key = 'fresh-provision-isolation-2026-001';
    $created = $action->handle($operator, $payload, $key);
    expect(fn () => $action->handle($other, $payload, $key))
        ->toThrow(ValidationException::class, 'already used with different or unverifiable details');

    app(PostgresTenantScope::class)->activate($created['tenant']->getKey());
    DB::table('audit_events')->where('tenant_id', $created['tenant']->getKey())
        ->where('action', 'platform.tenant.provisioned')->update([
            'metadata' => json_encode(['owner_invitation_email_hash' => hash('sha256', 'synthetic-owner@example.test')], JSON_THROW_ON_ERROR),
        ]);
    app(PostgresTenantScope::class)->clear();

    expect(fn () => $action->handle($operator, $payload, $key))
        ->toThrow(ValidationException::class, 'already used with different or unverifiable details');
    expect(DB::table('tenants')->count())->toBe(1);
});
