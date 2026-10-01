<?php

use App\Domain\Authentication\Actions\BootstrapPlatformOwner;
use App\Domain\Authentication\Models\AuthenticationEvent;
use App\Domain\Authentication\Support\TotpVerifier;
use App\Domain\ControlPlane\Models\Plan;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

it('bootstraps exactly one MFA-protected owner and issues an expiring revocable token', function (): void {
    $totp = app(TotpVerifier::class);
    $secret = $totp->generateSecret();
    $code = $totp->codeAt($secret, time());
    $password = 'Violet!Orbit-5729';
    $bootstrap = app(BootstrapPlatformOwner::class);

    $result = $bootstrap->handle(
        'Platform Owner',
        'owner@example.test',
        $password,
        $secret,
        $code,
    );

    expect($result['user']->isPlatformOperatorReady())->toBeTrue()
        ->and($result['recovery_codes'])->toHaveCount(10)
        ->and(AuthenticationEvent::query()->where('event_type', 'platform_owner_bootstrapped')->count())->toBe(1);

    expect(fn () => $bootstrap->handle(
        'Second Owner',
        'second@example.test',
        'Cobalt!Harbor-8341',
        $secret,
        $code,
    ))->toThrow(ValidationException::class, 'already been bootstrapped');

    $this->postJson('/api/v1/auth/tokens', [
        'email' => 'owner@example.test',
        'password' => $password,
        'device_name' => 'owner-workstation',
        'mfa_code' => '000000',
    ])->assertUnprocessable()
        ->assertJsonValidationErrorFor('email');

    $loginMfaCode = $totp->codeAt($secret, time() + 30);
    $tokenResponse = $this->postJson('/api/v1/auth/tokens', [
        'email' => 'owner@example.test',
        'password' => $password,
        'device_name' => 'owner-workstation',
        'mfa_code' => $loginMfaCode,
    ])->assertCreated()
        ->assertJsonPath('data.attributes.token_type', 'Bearer')
        ->assertJsonPath('data.attributes.tenant_id', null);

    $plainTextToken = $tokenResponse->json('data.attributes.token');
    expect($tokenResponse->json('data.attributes.abilities'))->toContain('platform:operator');
    $this->assertDatabaseCount('personal_access_tokens', 1);

    $this->postJson('/api/v1/auth/tokens', [
        'email' => 'owner@example.test',
        'password' => $password,
        'device_name' => 'replay-attempt',
        'mfa_code' => $loginMfaCode,
    ])->assertUnprocessable();
    $this->assertDatabaseCount('personal_access_tokens', 1);

    $this->withToken($plainTextToken)
        ->deleteJson('/api/v1/auth/token')
        ->assertNoContent();
    $this->assertDatabaseCount('personal_access_tokens', 0);
    expect(AuthenticationEvent::query()->where('event_type', 'access_token_revoked')->count())->toBe(1);
});

it('binds institution tokens to one active membership and denies a foreign tenant', function (): void {
    $user = User::query()->create([
        'name' => 'Institution Admin',
        'email' => 'admin@example.test',
        'password' => 'Cobalt!Harbor-8341',
        'status' => 'active',
        'email_verified_at' => now(),
    ]);
    $plan = Plan::query()->create([
        'code' => 'auth-boundary',
        'name' => 'Auth Boundary',
        'billing_intervals' => [],
        'features' => [],
        'limits' => [],
        'is_active' => true,
    ]);
    $tenantA = (string) Str::uuid7();
    $tenantB = (string) Str::uuid7();

    foreach ([[$tenantA, 'auth-a'], [$tenantB, 'auth-b']] as [$tenantId, $slug]) {
        DB::table('tenants')->insert([
            'id' => $tenantId,
            'plan_id' => $plan->getKey(),
            'slug' => $slug,
            'legal_name' => strtoupper($slug),
            'status' => 'active',
            'data_region' => 'pk-south',
            'currency' => 'PKR',
            'locale' => 'en-PK',
            'timezone' => 'Asia/Karachi',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $scope = app(PostgresTenantScope::class);
    $scope->activate($tenantA);
    DB::table('tenant_memberships')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $tenantA,
        'user_id' => $user->getKey(),
        'role_key' => 'institution_admin',
        'permissions' => json_encode(['sis.students.read'], JSON_THROW_ON_ERROR),
        'status' => 'active',
        'accepted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $scope->clear();

    $tokenResponse = $this->postJson('/api/v1/auth/tokens', [
        'email' => 'admin@example.test',
        'password' => 'Cobalt!Harbor-8341',
        'device_name' => 'admin-browser',
        'tenant_id' => $tenantA,
    ])->assertCreated()
        ->assertJsonPath('data.attributes.tenant_id', $tenantA);

    $abilities = $tokenResponse->json('data.attributes.abilities');
    expect($abilities)->toContain("tenant:{$tenantA}")
        ->and($abilities)->toContain('permission:sis.students.read')
        ->and($abilities)->not->toContain("tenant:{$tenantB}");

    $this->withToken($tokenResponse->json('data.attributes.token'))
        ->withHeader('X-Tenant-ID', $tenantB)
        ->postJson('/api/v1/identity/mfa/enrollments', ['method' => 'totp'])
        ->assertForbidden();
});

it('discovers only the institution contexts owned by valid school credentials', function (): void {
    $context = runtimeTenantContext('school-context-discovery');
    $password = 'Violet!School-5729';
    $context['actor']->forceFill(['password' => $password])->save();

    DB::table('academic_sessions')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $context['tenant_id'],
        'institution_id' => $context['institution_id'],
        'campus_id' => $context['campus_id'],
        'code' => '2026-27',
        'name' => 'Academic Year 2026-27',
        'starts_on' => '2026-08-01',
        'ends_on' => '2027-06-30',
        'status' => 'active',
        'is_current' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    app(PostgresTenantScope::class)->clear();
    app(\App\Contracts\Tenancy\TenantContext::class)->clear();

    $this->postJson('/api/v1/auth/school-contexts', [
        'email' => $context['actor']->email,
        'password' => $password,
    ])
        ->assertOk()
        ->assertJsonCount(1, 'data.attributes.contexts')
        ->assertJsonPath('data.attributes.contexts.0.tenant.id', $context['tenant_id'])
        ->assertJsonPath('data.attributes.contexts.0.tenant.currency', 'PKR')
        ->assertJsonPath('data.attributes.contexts.0.membership.role_key', 'institution_admin')
        ->assertJsonPath('data.attributes.contexts.0.institutions.0.id', $context['institution_id'])
        ->assertJsonPath('data.attributes.contexts.0.institutions.0.campuses.0.id', $context['campus_id'])
        ->assertJsonPath('data.attributes.contexts.0.institutions.0.campuses.0.academic_sessions.0.is_current', true);

    $this->postJson('/api/v1/auth/school-contexts', [
        'email' => $context['actor']->email,
        'password' => 'wrong-password',
    ])->assertUnprocessable()->assertJsonValidationErrorFor('email');
});

