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

    // Elevated administrator roles cannot bypass TOTP with password-only login.
    $this->postJson('/api/v1/auth/tokens', [
        'email' => 'admin@example.test',
        'password' => 'Cobalt!Harbor-8341',
        'device_name' => 'admin-without-factor',
        'tenant_id' => $tenantA,
    ])->assertUnprocessable();

    // The original cross-school boundary test uses a non-MFA-required registrar.
    $scope->activate($tenantA);
    DB::table('tenant_memberships')->where('user_id', $user->getKey())
        ->update(['role_key' => 'registrar']);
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

it('rate-limits repeated credential attempts with 429 while credential denial stays 422', function (): void {
    $totp = app(TotpVerifier::class);
    $secret = $totp->generateSecret();
    $code = $totp->codeAt($secret, time());
    app(BootstrapPlatformOwner::class)->handle(
        'Throttle Owner',
        'throttle-owner@example.test',
        'Violet!Orbit-5729',
        $secret,
        $code,
    );

    // The documented window is 5 credential requests per minute per
    // email+IP (AppServiceProvider); the OpenAPI contract lists 429 as
    // this endpoint's own response, distinct from a 422 denial. Each of
    // the first five wrong-password attempts reaches the credential
    // check and is denied there.
    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/v1/auth/tokens', [
            'email' => 'throttle-owner@example.test',
            'password' => 'wrong-password-'.$attempt,
            'device_name' => 'throttle-probe',
        ])->assertUnprocessable()
            ->assertJsonValidationErrorFor('email');
    }

    // The sixth attempt inside the same window is answered by the
    // transport limiter before it can reach the credential check.
    $this->postJson('/api/v1/auth/tokens', [
        'email' => 'throttle-owner@example.test',
        'password' => 'wrong-password-6',
        'device_name' => 'throttle-probe',
    ])->assertTooManyRequests();

    // The two mechanisms stay distinct: only the five attempts that
    // reached the action recorded failures, and five failures do not
    // trip the separate account lockout (10 failures, 15 minutes).
    $owner = User::query()->where('email', 'throttle-owner@example.test')->firstOrFail();
    expect((int) $owner->failed_authentication_count)->toBe(5)
        ->and($owner->locked_until)->toBeNull();
});
