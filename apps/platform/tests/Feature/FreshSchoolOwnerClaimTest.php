<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Authentication\Support\TotpVerifier;
use App\Domain\ControlPlane\Actions\ProvisionTenant;
use App\Domain\ControlPlane\Models\Plan;
use App\Domain\Identity\Actions\BeginMfaEnrollment;
use App\Domain\Identity\Actions\VerifyMfaEnrollment;
use App\Domain\Onboarding\Actions\ApproveTenantActivation;
use App\Domain\Onboarding\Actions\ConfigureFreshSchoolAcademics;
use App\Domain\Onboarding\Actions\RequestTenantActivation;
use App\Domain\Onboarding\Actions\VerifyFreshSchoolLaunchReadiness;
use App\Domain\Onboarding\Support\FreshSchoolOwnerIdentity;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function ownerClaimFixture(string $label): array
{
    $operator = User::query()->create([
        'name' => 'Synthetic Platform Operator',
        'email' => 'platform-'.$label.'@example.test',
        'password' => 'not-used',
        'platform_role' => 'platform_super_admin',
        'status' => 'active',
        'email_verified_at' => now(),
        'platform_mfa_verified_at' => now(),
    ]);
    Plan::query()->create([
        'code' => 'claim-'.$label, 'name' => 'Claim Fixture',
        'billing_intervals' => [], 'features' => [], 'limits' => [], 'is_active' => true,
    ]);
    $created = app(ProvisionTenant::class)->handle($operator, [
        'legal_name' => 'Synthetic School',
        'slug' => 'claim-'.$label,
        'plan_code' => 'claim-'.$label,
        'data_region' => 'pk-south',
        'currency' => 'PKR',
        'locale' => 'en-PK',
        'timezone' => 'Asia/Karachi',
        'institution_name' => 'Synthetic Institution',
        'campus_name' => 'Main',
        'campus_code' => 'MAIN',
        'owner_email' => 'school-owner-'.$label.'@example.test',
    ], 'provision-owner-claim-'.$label);
    app(PostgresTenantScope::class)->clear();
    app(TenantContext::class)->clear();

    return [$operator, $created['tenant']->getKey(), 'school-owner-'.$label.'@example.test'];
}

function ownerClaimInvitation(object $test, User $operator, string $tenantId, string $email): array
{
    Sanctum::actingAs($operator, ['platform:operator', 'platform-role:platform_super_admin']);

    return $test->postJson('/api/v1/platform/tenants/'.$tenantId.'/fresh-setup/owner-invitations', [
        'invitation_key' => 'claim-owner-'.$tenantId,
        'email' => $email,
        'expires_at' => now()->addHours(24)->toIso8601String(),
    ])->assertCreated()->json();
}

it('claims a verified fresh owner once and blocks manual owner-identity evidence', function (): void {
    [$operator, $tenantId, $email] = ownerClaimFixture('positive');
    Sanctum::actingAs($operator, ['platform:operator', 'platform-role:platform_super_admin']);
    $this->postJson('/api/v1/platform/tenants/'.$tenantId.'/fresh-setup/steps', [
        'step_key' => 'owner_identity',
        'evidence_checksum' => hash('sha256', 'forged'),
        'completed_at' => now()->toIso8601String(),
    ])->assertUnprocessable();

    $invite = ownerClaimInvitation($this, $operator, $tenantId, $email);
    expect($invite['meta']['invitation_token'])->toHaveLength(64);
    $claim = [
        'tenant_id' => $tenantId,
        'invitation_id' => $invite['data']['id'],
        'invitation_token' => $invite['meta']['invitation_token'],
        'email' => $email,
        'name' => 'Synthetic Owner',
        'password' => 'Violet!Orbit-5729',
    ];
    $this->postJson('/api/v1/auth/fresh-school-owner/claim', $claim)
        ->assertCreated()->assertJsonPath('data.status', 'pending_mfa');

    $this->getJson('/api/v1/platform/tenants/'.$tenantId)->assertOk()
        ->assertJsonPath('data.attributes.portfolio.fresh_setup.owner_claimed', true)
        ->assertJsonPath('data.attributes.portfolio.fresh_setup.can_request_activation', false);
    $this->postJson('/api/v1/auth/fresh-school-owner/claim', $claim)->assertUnprocessable();
    app(PostgresTenantScope::class)->activate($tenantId);
    try {
        expect(DB::table('tenant_memberships')->where('role_key', 'tenant_owner')->count())->toBe(1)
            ->and(DB::table('tenant_memberships')->value('status'))->toBe('pending_mfa')
            ->and(DB::table('students')->count())->toBe(0)
            ->and(DB::table('households')->count())->toBe(0)
            ->and(DB::table('guardians')->count())->toBe(0);
        $run = DB::table('tenant_onboarding_runs')->where('tenant_id', $tenantId)->first();
        expect(FreshSchoolOwnerIdentity::claimed($run))->toBeTrue();
    } finally {
        app(PostgresTenantScope::class)->clear();
    }
});

it('rejects a redirected recipient, invalid claim proof and cross-school invitation', function (): void {
    [$operator, $tenantId, $email] = ownerClaimFixture('boundary-a');
    [, $otherId] = ownerClaimFixture('boundary-b');
    Sanctum::actingAs($operator, ['platform:operator', 'platform-role:platform_super_admin']);
    $this->postJson('/api/v1/platform/tenants/'.$tenantId.'/fresh-setup/owner-invitations', [
        'invitation_key' => 'redirect-owner-'.$tenantId,
        'email' => 'stranger@example.test',
        'expires_at' => now()->addDay()->toIso8601String(),
    ])->assertUnprocessable();

    $invite = ownerClaimInvitation($this, $operator, $tenantId, $email);
    $payload = [
        'tenant_id' => $tenantId,
        'invitation_id' => $invite['data']['id'],
        'invitation_token' => $invite['meta']['invitation_token'],
        'email' => $email,
        'name' => 'Synthetic Owner',
        'password' => 'Violet!Orbit-5729',
    ];

    $this->postJson('/api/v1/auth/fresh-school-owner/claim', array_replace($payload, [
        'invitation_token' => str_repeat('0', 64),
    ]))->assertUnprocessable();
    $this->postJson('/api/v1/auth/fresh-school-owner/claim', array_replace($payload, [
        'tenant_id' => $otherId,
    ]))->assertNotFound();
    $this->postJson('/api/v1/auth/fresh-school-owner/claim', array_replace($payload, [
        'email' => 'someone-else@example.test',
    ]))->assertUnprocessable();
    expect(User::query()->where('email', $email)->exists())->toBeFalse();
});

it('activates a new owner with a real encrypted TOTP challenge and one-time recovery codes', function (): void {
    [$operator, $tenantId, $email] = ownerClaimFixture('mfa-positive');
    $invite = ownerClaimInvitation($this, $operator, $tenantId, $email);
    $password = 'Violet!Orbit-5729';
    $this->postJson('/api/v1/auth/fresh-school-owner/claim', [
        'tenant_id' => $tenantId,
        'invitation_id' => $invite['data']['id'],
        'invitation_token' => $invite['meta']['invitation_token'],
        'email' => $email,
        'name' => 'Synthetic Owner',
        'password' => $password,
    ])->assertCreated();

    $login = [
        'email' => $email,
        'password' => $password,
        'device_name' => 'synthetic-owner-mfa',
        'tenant_id' => $tenantId,
    ];
    $this->postJson('/api/v1/auth/tokens', $login)->assertUnprocessable();

    app(PostgresTenantScope::class)->activate($tenantId);
    app(TenantContext::class)->initialize(tenantId: $tenantId);
    try {
        app(ConfigureFreshSchoolAcademics::class)->handle($operator, $tenantId, [
            'session' => ['code' => '2026-27', 'name' => 'Synthetic Academic Year',
                'starts_on' => '2026-09-01', 'ends_on' => '2027-06-30'],
            'program' => ['code' => 'PRIMARY', 'name' => 'Primary School'],
            'classes' => [
                ['code' => 'G1', 'name' => 'Grade One', 'sections' => [
                    ['code' => 'A', 'name' => 'Section A', 'capacity' => 30],
                ]],
            ],
        ]);
        app(VerifyFreshSchoolLaunchReadiness::class)->handle($operator, $tenantId);
        $requested = app(RequestTenantActivation::class)->handle($operator, $tenantId, [
            'request_key' => 'mfa-activation-'.$tenantId,
            'readiness_checksum' => hash('sha256', 'mfa-readiness'),
        ]);
        app(ApproveTenantActivation::class)->handle(
            $operator, (string) $requested['request']->id, null, true,
        );
    } finally {
        app(PostgresTenantScope::class)->clear();
        app(TenantContext::class)->clear();
    }

    $limited = $this->postJson('/api/v1/auth/tokens', $login)
        ->assertCreated()->json('data.attributes.abilities');
    expect($limited)->toContain("tenant:{$tenantId}")
        ->and($limited)->toContain('identity:mfa:enroll')
        ->and($limited)->not->toContain('tenant:access');

    $owner = User::query()->where('email', $email)->firstOrFail();
    app(PostgresTenantScope::class)->activate($tenantId);
    app(TenantContext::class)->initialize(tenantId: $tenantId);
    try {
        expect(fn () => app(BeginMfaEnrollment::class)->handle($owner, 'webauthn'))
            ->toThrow(ValidationException::class);

        $started = app(BeginMfaEnrollment::class)->handle($owner, 'totp');
        $enrollment = $started['enrollment'];
        $uri = (string) $started['activation_payload'];
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        $secret = (string) ($query['secret'] ?? '');
        expect($secret)->toBeString()->not->toBeEmpty();
        expect($enrollment->getAttribute('secret_reference'))->toStartWith('encrypted:v1:')
            ->not->toContain($secret);

        expect(fn () => app(VerifyMfaEnrollment::class)->handle($owner, $enrollment, '00000000'))
            ->toThrow(ValidationException::class);

        $originalChecksum = (string) $enrollment->getAttribute('challenge_checksum');
        $enrollment->forceFill(['challenge_checksum' => hash('sha256', 'tampered')])->save();
        $validCode = app(TotpVerifier::class)->codeAt($secret, time());
        expect(fn () => app(VerifyMfaEnrollment::class)->handle($owner, $enrollment, $validCode))
            ->toThrow(ValidationException::class);
        $enrollment->forceFill(['challenge_checksum' => $originalChecksum])->save();

        $verified = app(VerifyMfaEnrollment::class)->handle($owner, $enrollment, $validCode);
        expect($verified['replayed'])->toBeFalse()
            ->and($verified['recovery_codes'])->toHaveCount(10)
            ->and(DB::table('tenant_memberships')->where('user_id', $owner->getKey())->value('status'))->toBe('active');
        $replay = app(VerifyMfaEnrollment::class)->handle($owner, $enrollment, $validCode);
        expect($replay['replayed'])->toBeTrue()
            ->and($replay['recovery_codes'])->toBeEmpty();
        expect(fn () => app(BeginMfaEnrollment::class)->handle($owner, 'totp'))
            ->toThrow(ValidationException::class);
        foreach (['students', 'households', 'guardians', 'enrollments'] as $table) {
            expect(DB::table($table)->count())->toBe(0);
        }
    } finally {
        app(PostgresTenantScope::class)->clear();
        app(TenantContext::class)->clear();
    }

    // An activated owner must pass a new per-login factor, not just have enrolled.
    $before = DB::table('personal_access_tokens')->count();
    $this->postJson('/api/v1/auth/tokens', $login)
        ->assertUnprocessable()->assertJsonValidationErrorFor('email');
    $this->postJson('/api/v1/auth/tokens', [...$login, 'mfa_code' => 'not-a-totp'])
        ->assertUnprocessable();
    $this->postJson('/api/v1/auth/tokens', [...$login, 'password' => 'incorrect-password', 'mfa_code' => $validCode])
        ->assertUnprocessable();
    expect(DB::table('personal_access_tokens')->count())->toBe($before);

    // Password-only discovery must neither bypass MFA nor clear failed MFA attempts.
    $failures = (int) User::query()->whereKey($owner->getKey())->value('failed_authentication_count');
    expect($failures)->toBeGreaterThan(0);
    $this->postJson('/api/v1/auth/school-contexts', [
        'email' => $email,
        'password' => $password,
    ])->assertOk()->assertJsonPath('data.attributes.contexts.0.membership.access_state', 'ready');
    expect((int) User::query()->whereKey($owner->getKey())->value('failed_authentication_count'))->toBe($failures);

    $active = $this->postJson('/api/v1/auth/tokens', [...$login, 'mfa_code' => $validCode])
        ->assertCreated()->json('data.attributes.abilities');
    expect($active)->toContain('tenant:access')
        ->and($active)->toContain('role:tenant_owner')
        ->and($active)->not->toContain('identity:mfa:enroll');

    // A captured TOTP is spent: it cannot mint another token concurrently or on retry.
    $this->postJson('/api/v1/auth/tokens', [...$login, 'mfa_code' => $validCode])
        ->assertUnprocessable();
    $nextCode = app(TotpVerifier::class)->codeAt($secret, time() + 30);
    $this->postJson('/api/v1/auth/tokens', [...$login, 'mfa_code' => $nextCode])
        ->assertCreated()->assertJsonPath('data.attributes.tenant_id', $tenantId);
});
