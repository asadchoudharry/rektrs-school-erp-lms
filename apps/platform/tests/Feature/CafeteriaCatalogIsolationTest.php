<?php

use App\Contracts\Tenancy\TenantContext;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

require_once __DIR__.'/../Support/CafeteriaTestHelpers.php';

it('M3-A18 rejects a cross-tenant menu reference', function (): void {
    $first = runtimeTenantContext('cafeteria-parent-a');
    $id = $this->postJson('/api/v1/cafeteria/menus', cafeteriaMenuInput(), $first['headers'])
        ->assertCreated()->json('data.id');
    $second = runtimeTenantContext('cafeteria-parent-b');
    $this->postJson('/api/v1/cafeteria/menu-items', [
        'menu_id' => $id,
        'name' => 'Invalid reference',
        'price_minor' => 100,
        'request_key' => (string) Str::uuid7(),
    ], $second['headers'])->assertUnprocessable()->assertJsonValidationErrors('menu_id');
});

it('scopes catalog records to the active campus while PostgreSQL RLS enforces tenant ownership', function (): void {
    $runtime = runtimeTenantContext('cafeteria-campus-isolation');
    $menu = $this->postJson('/api/v1/cafeteria/menus', cafeteriaMenuInput(), $runtime['headers'])
        ->assertCreated()->json('data.id');

    $otherCampus = (string) Str::uuid7();
    app(PostgresTenantScope::class)->activate($runtime['tenant_id']);
    DB::table('campuses')->insert([
        'id' => $otherCampus,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'name' => 'Other campus',
        'code' => 'OTHER-'.strtoupper(substr($otherCampus, 0, 6)),
        'status' => 'active',
        'timezone' => 'Asia/Karachi',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    app(PostgresTenantScope::class)->clear();
    app(TenantContext::class)->initialize(
        tenantId: $runtime['tenant_id'],
        institutionId: $runtime['institution_id'],
        campusId: $otherCampus,
    );

    $this->withHeaders([...$runtime['headers'], 'X-Campus-ID' => $otherCampus])
        ->getJson('/api/v1/cafeteria/menus')
        ->assertOk()->assertJsonCount(0, 'data');

    app(PostgresTenantScope::class)->activate($runtime['tenant_id']);
    expect(DB::table('cafeteria_menus')->where('id', $menu)->exists())->toBeTrue();
});

it('allows the same request key in different campuses of one tenant', function (): void {
    $runtime = runtimeTenantContext('cafeteria-campus-key');
    $key = (string) Str::uuid7();

    $this->postJson('/api/v1/cafeteria/menus', [
        'name' => 'Main Campus Menu',
        'request_key' => $key,
    ], $runtime['headers'])->assertCreated();

    $otherCampus = (string) Str::uuid7();
    app(PostgresTenantScope::class)->activate($runtime['tenant_id']);
    DB::table('campuses')->insert([
        'id' => $otherCampus,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'name' => 'Second campus',
        'code' => 'SECOND-'.strtoupper(substr($otherCampus, 0, 6)),
        'status' => 'active',
        'timezone' => 'Asia/Karachi',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->withHeaders([...$runtime['headers'], 'X-Campus-ID' => $otherCampus])
        ->postJson('/api/v1/cafeteria/menus', [
            'name' => 'Second Campus Menu',
            'request_key' => $key,
        ])->assertCreated();
});

it('keeps catalog detail and child creation isolated to the active campus', function (): void {
    $runtime = runtimeTenantContext('cafeteria-campus-detail');
    $menu = $this->postJson('/api/v1/cafeteria/menus', cafeteriaMenuInput(), $runtime['headers'])
        ->assertCreated()->json('data.id');

    $otherCampus = (string) Str::uuid7();
    app(PostgresTenantScope::class)->activate($runtime['tenant_id']);
    DB::table('campuses')->insert([
        'id' => $otherCampus,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'name' => 'Isolated campus',
        'code' => 'ISOLATED-'.strtoupper(substr($otherCampus, 0, 6)),
        'status' => 'active',
        'timezone' => 'Asia/Karachi',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    app(PostgresTenantScope::class)->clear();
    app(TenantContext::class)->initialize(
        tenantId: $runtime['tenant_id'],
        institutionId: $runtime['institution_id'],
        campusId: $otherCampus,
    );

    $headers = [...$runtime['headers'], 'X-Campus-ID' => $otherCampus];

    $this->withHeaders($headers)
        ->getJson("/api/v1/cafeteria/menus/{$menu}")
        ->assertNotFound();

    $this->withHeaders($headers)
        ->postJson('/api/v1/cafeteria/menu-items', [
            'menu_id' => $menu,
            'name' => 'Cross-campus item',
            'price_minor' => 100,
            'request_key' => (string) Str::uuid7(),
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('menu_id');
});

