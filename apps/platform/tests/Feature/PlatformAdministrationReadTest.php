<?php

use App\Domain\ControlPlane\Models\Plan;
use App\Domain\ControlPlane\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('reads the live platform portfolio through tenant RLS without disclosing provider identities', function (): void {
    $actor = User::query()->create([
        'name' => 'Platform Owner',
        'email' => 'platform-read-owner@example.test',
        'password' => 'not-used-in-test',
        'platform_role' => 'platform_super_admin',
        'status' => 'active',
        'email_verified_at' => now(),
        'platform_mfa_verified_at' => now(),
    ]);
    Sanctum::actingAs($actor, ['platform:operator', 'platform-role:platform_super_admin']);

    $growth = Plan::query()->create([
        'code' => 'growth-read',
        'name' => 'Growth Read',
        'billing_intervals' => ['month' => ['currency' => 'PKR', 'minor' => 250000]],
        'features' => ['sis.students', 'finance.fees'],
        'limits' => ['sis.students' => ['max' => 2500]],
        'is_active' => true,
    ]);
    $scale = Plan::query()->create([
        'code' => 'scale-read',
        'name' => 'Scale Read',
        'billing_intervals' => ['month' => ['currency' => 'PKR', 'minor' => 500000]],
        'features' => ['sis.students', 'finance.fees', 'lms.courses'],
        'limits' => ['sis.students' => ['max' => 10000]],
        'is_active' => true,
    ]);

    $tenantA = Tenant::query()->create([
        'plan_id' => $growth->getKey(),
        'slug' => 'alpha-school',
        'legal_name' => 'Alpha School',
        'status' => 'active',
        'data_region' => 'pk-south',
        'currency' => 'PKR',
        'locale' => 'en-PK',
        'timezone' => 'Asia/Karachi',
    ]);
    $tenantB = Tenant::query()->create([
        'plan_id' => $scale->getKey(),
        'slug' => 'beta-school',
        'legal_name' => 'Beta School',
        'status' => 'onboarding',
        'data_region' => 'sa-central',
        'currency' => 'SAR',
        'locale' => 'en-SA',
        'timezone' => 'Asia/Riyadh',
    ]);

    $seedTenant = function (Tenant $tenant, string $suffix, string $providerSecret): void {
        $scope = app(PostgresTenantScope::class);
        $tenantId = (string) $tenant->getKey();
        $institutionId = (string) Str::uuid7();
        $runId = (string) Str::uuid7();
        $scope->activate($tenantId);

        try {
            DB::table('institutions')->insert([
                'id' => $institutionId,
                'tenant_id' => $tenantId,
                'name' => "{$suffix} Institution",
                'status' => 'active',
                'timezone' => 'Asia/Karachi',
                'locale' => 'en-PK',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('campuses')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'institution_id' => $institutionId,
                'name' => "{$suffix} Campus",
                'code' => strtoupper($suffix),
                'status' => 'active',
                'timezone' => 'Asia/Karachi',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('subscriptions')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'plan_id' => $tenant->plan_id,
                'provider' => 'stripe',
                'provider_customer_id' => "cus_{$providerSecret}",
                'provider_subscription_id' => "sub_{$providerSecret}",
                'status' => 'active',
                'cycle' => 'month',
                'seats' => 500,
                'version' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('feature_entitlements')->insert([
                [
                    'id' => (string) Str::uuid7(),
                    'tenant_id' => $tenantId,
                    'feature_key' => 'sis.students',
                    'enabled' => true,
                    'source' => 'plan',
                    'limits' => json_encode(['max' => 2500], JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'id' => (string) Str::uuid7(),
                    'tenant_id' => $tenantId,
                    'feature_key' => 'lms.courses',
                    'enabled' => $suffix === 'B',
                    'source' => 'plan',
                    'limits' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);
            DB::table('tenant_onboarding_runs')->insert([
                'id' => $runId,
                'tenant_id' => $tenantId,
                'onboarding_key' => "platform-read-{$suffix}",
                'status' => $suffix === 'A' ? 'completed' : 'in_progress',
                'required_steps' => json_encode(['organization', 'campus', 'activation'], JSON_THROW_ON_ERROR),
                'completed_step_count' => $suffix === 'A' ? 3 : 2,
                'blocking_item_count' => $suffix === 'A' ? 0 : 1,
                'configuration_checksum' => hash('sha256', "config-{$suffix}"),
                'requested_by_hash' => hash('sha256', "requester-{$suffix}"),
                'activated_at' => $suffix === 'A' ? now() : null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tenant_onboarding_steps')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'tenant_onboarding_run_id' => $runId,
                'step_key' => 'organization',
                'status' => 'completed',
                'evidence_checksum' => hash('sha256', "step-{$suffix}"),
                'template_version' => 'v1',
                'completed_by_hash' => hash('sha256', "completer-{$suffix}"),
                'completed_at' => now(),
                'created_at' => now(),
            ]);
            DB::table('audit_events')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => "platform.read.{$suffix}",
                'aggregate_type' => 'tenant',
                'aggregate_id' => $tenantId,
                'metadata' => json_encode(['private' => $providerSecret], JSON_THROW_ON_ERROR),
                'occurred_at' => now(),
                'created_at' => now(),
            ]);
        } finally {
            $scope->clear();
        }
    };

    $seedTenant($tenantA, 'A', 'alpha-secret');
    $seedTenant($tenantB, 'B', 'beta-secret');

    $this->getJson('/api/v1/platform/overview')
        ->assertOk()
        ->assertJsonPath('data.attributes.tenants.total', 2)
        ->assertJsonPath('data.attributes.plans.active', 2);

    $list = $this->getJson('/api/v1/platform/tenants?limit=10')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonCount(2, 'data.attributes.tenants');
    expect($list->json('data.attributes.tenants.0.portfolio.institution_count'))->toBe(1)
        ->and($list->json('data.attributes.tenants.1.portfolio.institution_count'))->toBe(1);

    $detail = $this->getJson('/api/v1/platform/tenants/'.$tenantA->getKey())
        ->assertOk()
        ->assertJsonPath('data.id', $tenantA->getKey())
        ->assertJsonPath('data.attributes.portfolio.institutions.0.name', 'A Institution')
        ->assertJsonPath('data.attributes.portfolio.campuses.0.name', 'A Campus')
        ->assertJsonPath('data.attributes.portfolio.onboarding.status', 'completed')
        ->assertJsonPath('data.attributes.portfolio.recent_audit_actions.0.action', 'platform.read.A');

    $encoded = $detail->getContent();
    expect($encoded)->not->toContain('alpha-secret')
        ->and($encoded)->not->toContain('beta-secret')
        ->and($encoded)->not->toContain('provider_customer_id')
        ->and($encoded)->not->toContain('provider_subscription_id')
        ->and($encoded)->not->toContain('requested_by_hash')
        ->and($encoded)->not->toContain('configuration_checksum')
        ->and($encoded)->not->toContain('metadata');

    $this->getJson('/api/v1/platform/tenants?q=Beta')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.attributes.tenants.0.id', $tenantB->getKey());

    $this->getJson('/api/v1/platform/plans')
        ->assertOk()
        ->assertJsonCount(2, 'data.attributes.plans');
});

it('denies platform portfolio reads to a tenant-only identity', function (): void {
    $actor = User::query()->create([
        'name' => 'Tenant Only Admin',
        'email' => 'tenant-only-platform-read@example.test',
        'password' => 'not-used-in-test',
        'platform_role' => null,
        'status' => 'active',
        'email_verified_at' => now(),
    ]);
    Sanctum::actingAs($actor, ['tenant:00000000-0000-4000-8000-000000000001', 'tenant:access']);

    $this->getJson('/api/v1/platform/overview')->assertForbidden();
    $this->getJson('/api/v1/platform/tenants')->assertForbidden();
    $this->getJson('/api/v1/platform/plans')->assertForbidden();
});
