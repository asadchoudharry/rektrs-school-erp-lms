<?php

use App\Domain\Authentication\Models\AuthenticationEvent;
use App\Domain\ControlPlane\Models\Plan;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('discovers only the authenticated users active school context and current session', function (): void {
    $password = 'Cobalt!Harbor-8341';
    $user = User::query()->create([
        'name' => 'School Administrator',
        'email' => 'school-admin@example.test',
        'password' => $password,
        'status' => 'active',
        'email_verified_at' => now(),
    ]);
    $plan = Plan::query()->create([
        'code' => 'school-context-discovery',
        'name' => 'School Context Discovery',
        'billing_intervals' => [],
        'features' => [],
        'limits' => [],
        'is_active' => true,
    ]);

    $tenantId = (string) Str::uuid7();
    $foreignTenantId = (string) Str::uuid7();
    foreach ([
        [$tenantId, 'school-alpha', 'School Alpha'],
        [$foreignTenantId, 'school-foreign', 'Foreign School'],
    ] as [$id, $slug, $name]) {
        DB::table('tenants')->insert([
            'id' => $id,
            'plan_id' => $plan->getKey(),
            'slug' => $slug,
            'legal_name' => $name,
            'status' => 'active',
            'data_region' => 'pk-south',
            'currency' => 'PKR',
            'locale' => 'en-PK',
            'timezone' => 'Asia/Karachi',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $institutionId = (string) Str::uuid7();
    $campusId = (string) Str::uuid7();
    $sessionId = (string) Str::uuid7();
    $scope = app(PostgresTenantScope::class);
    $scope->activate($tenantId);
    try {
        DB::table('tenant_memberships')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $tenantId,
            'user_id' => $user->getKey(),
            'role_key' => 'registrar',
            'permissions' => json_encode(['sis.students.read'], JSON_THROW_ON_ERROR),
            'status' => 'active',
            'accepted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('institutions')->insert([
            'id' => $institutionId,
            'tenant_id' => $tenantId,
            'name' => 'School Alpha Main',
            'status' => 'active',
            'timezone' => 'Asia/Karachi',
            'locale' => 'en-PK',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('campuses')->insert([
            'id' => $campusId,
            'tenant_id' => $tenantId,
            'institution_id' => $institutionId,
            'name' => 'Main Campus',
            'code' => 'MAIN',
            'status' => 'active',
            'timezone' => 'Asia/Karachi',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('academic_sessions')->insert([
            'id' => $sessionId,
            'tenant_id' => $tenantId,
            'institution_id' => $institutionId,
            'campus_id' => $campusId,
            'code' => '2026-27',
            'name' => 'Academic Year 2026-27',
            'starts_on' => '2026-08-01',
            'ends_on' => '2027-06-30',
            'status' => 'active',
            'is_current' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    } finally {
        $scope->clear();
    }

    $this->postJson('/api/v1/auth/school-contexts', [
        'email' => 'school-admin@example.test',
        'password' => 'wrong-password',
    ])->assertUnprocessable()
        ->assertJsonValidationErrorFor('email');

    $response = $this->postJson('/api/v1/auth/school-contexts', [
        'email' => 'school-admin@example.test',
        'password' => $password,
    ])->assertOk()
        ->assertJsonCount(1, 'data.attributes.contexts')
        ->assertJsonPath('data.attributes.contexts.0.tenant.id', $tenantId)
        ->assertJsonPath('data.attributes.contexts.0.tenant.name', 'School Alpha')
        ->assertJsonPath('data.attributes.contexts.0.tenant.currency', 'PKR')
        ->assertJsonPath('data.attributes.contexts.0.membership.role_key', 'registrar')
        ->assertJsonPath('data.attributes.contexts.0.membership.access_state', 'ready')
        ->assertJsonPath('data.attributes.contexts.0.institutions.0.id', $institutionId)
        ->assertJsonPath('data.attributes.contexts.0.institutions.0.campuses.0.id', $campusId)
        ->assertJsonPath('data.attributes.contexts.0.institutions.0.campuses.0.academic_sessions.0.id', $sessionId)
        ->assertJsonPath('data.attributes.contexts.0.institutions.0.campuses.0.academic_sessions.0.is_current', true);

    expect(json_encode($response->json(), JSON_THROW_ON_ERROR))
        ->not->toContain($foreignTenantId)
        ->not->toContain('sis.students.read')
        ->not->toContain('password')
        ->not->toContain('token');

    $this->postJson('/api/v1/auth/tokens', [
        'email' => 'school-admin@example.test',
        'password' => $password,
        'device_name' => 'school-context-test',
        'tenant_id' => $response->json('data.attributes.contexts.0.tenant.id'),
    ])->assertCreated()
        ->assertJsonPath('data.attributes.tenant_id', $tenantId);

    expect(AuthenticationEvent::query()->where('event_type', 'school_context_discovered')->count())->toBe(2);
});

it('marks memberships that require MFA as unavailable for a full school session', function (): void {
    $password = 'Violet!Orbit-5729';
    $user = User::query()->create([
        'name' => 'MFA Pending User',
        'email' => 'mfa-pending@example.test',
        'password' => $password,
        'status' => 'active',
        'email_verified_at' => now(),
    ]);
    $plan = Plan::query()->create([
        'code' => 'school-context-mfa',
        'name' => 'School Context MFA',
        'billing_intervals' => [],
        'features' => [],
        'limits' => [],
        'is_active' => true,
    ]);
    $tenantId = (string) Str::uuid7();
    DB::table('tenants')->insert([
        'id' => $tenantId,
        'plan_id' => $plan->getKey(),
        'slug' => 'school-mfa',
        'legal_name' => 'School MFA',
        'status' => 'active',
        'data_region' => 'pk-south',
        'currency' => 'PKR',
        'locale' => 'en-PK',
        'timezone' => 'Asia/Karachi',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $scope = app(PostgresTenantScope::class);
    $scope->activate($tenantId);
    try {
        DB::table('tenant_memberships')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $tenantId,
            'user_id' => $user->getKey(),
            'role_key' => 'teacher',
            'permissions' => '[]',
            'status' => 'pending_mfa',
            'mfa_required_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    } finally {
        $scope->clear();
    }

    $this->postJson('/api/v1/auth/school-contexts', [
        'email' => 'mfa-pending@example.test',
        'password' => $password,
    ])->assertOk()
        ->assertJsonPath('data.attributes.contexts.0.membership.access_state', 'mfa_enrollment_required');
});
