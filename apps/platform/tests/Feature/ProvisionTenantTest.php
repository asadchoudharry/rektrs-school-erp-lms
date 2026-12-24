<?php

use App\Domain\ControlPlane\Models\Plan;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('provisions a tenant idempotently with institution campus subscription entitlements and audit', function (): void {
    $actor = User::query()->create([
        'name' => 'Platform Owner',
        'email' => 'owner@example.test',
        'password' => 'not-used-in-test',
        'platform_role' => 'platform_super_admin',
        'email_verified_at' => now(),
        'platform_mfa_verified_at' => now(),
    ]);
    Sanctum::actingAs($actor, ['platform:operator']);

    Plan::query()->create([
        'code' => 'growth',
        'name' => 'Growth',
        'billing_intervals' => ['month' => ['currency' => 'PKR', 'minor' => 250000]],
        'features' => ['sis.students', 'finance.fees'],
        'limits' => ['sis.students' => ['max' => 2500]],
        'is_active' => true,
    ]);

    $payload = [
        'legal_name' => 'Example Education Group',
        'slug' => 'example-education',
        'plan_code' => 'growth',
        'data_region' => 'pk-south',
        'currency' => 'PKR',
        'locale' => 'en-PK',
        'timezone' => 'Asia/Karachi',
        'institution_name' => 'Example School',
        'campus_name' => 'Main Campus',
        'campus_code' => 'MAIN',
        'owner_email' => 'tenant-owner@example.test',
    ];
    $headers = ['Idempotency-Key' => 'tenant-example-20260727'];

    $created = $this->postJson('/api/v1/platform/tenants', $payload, $headers)
        ->assertCreated()
        ->assertJsonPath('data.attributes.status', 'onboarding');

    $tenantId = $created->json('data.id');

    $this->postJson('/api/v1/platform/tenants', $payload, $headers)
        ->assertOk()
        ->assertJsonPath('data.id', $tenantId);

    app(PostgresTenantScope::class)->activate($tenantId);

    $this->assertDatabaseCount('tenants', 1);
    $this->assertDatabaseCount('institutions', 1);
    $this->assertDatabaseCount('campuses', 1);
    $this->assertDatabaseCount('subscriptions', 1);
    $this->assertDatabaseCount('feature_entitlements', 2);
    $this->assertDatabaseCount('tenant_onboarding_runs', 1);
    $this->assertDatabaseCount('tenant_onboarding_steps', 4);
    $this->assertDatabaseHas('tenant_onboarding_runs', [
        'tenant_id' => $tenantId,
        'status' => 'in_progress',
        'data_setup_mode' => 'fresh_start',
        'completed_step_count' => 4,
    ]);
    foreach (['students', 'households', 'guardians', 'student_guardians', 'enrollments', 'legacy_record_links', 'tenant_import_plans'] as $table) {
        $this->assertDatabaseCount($table, 0);
    }
    $this->assertDatabaseHas('audit_events', [
        'tenant_id' => $tenantId,
        'action' => 'platform.tenant.provisioned',
    ]);
});

it('denies tenant provisioning to a non-platform identity', function (): void {
    $actor = User::query()->create([
        'name' => 'Institution Admin',
        'email' => 'admin@example.test',
        'password' => 'not-used-in-test',
        'platform_role' => null,
    ]);
    Sanctum::actingAs($actor);

    $this->postJson('/api/v1/platform/tenants', [])
        ->assertForbidden();
});
