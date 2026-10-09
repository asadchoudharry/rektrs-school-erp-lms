<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Actions\ProvisionTenant;
use App\Domain\ControlPlane\Models\Plan;
use App\Domain\Onboarding\Support\FreshSchoolOwnerIdentity;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
