<?php

use App\Contracts\Tenancy\TenantContext;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

require_once __DIR__.'/../Support/CafeteriaTestHelpers.php';

it('M3-A01 starts with an empty cafeteria catalog', function (): void {
    $runtime = runtimeTenantContext('cafeteria-empty');

    foreach (['menus', 'menu-items', 'meal-plans'] as $resource) {
        $this->getJson("/api/v1/cafeteria/{$resource}", $runtime['headers'])
            ->assertOk()->assertJsonCount(0, 'data');
    }
});

it('M3-A16 hides records belonging to other tenants', function (): void {
    $first = runtimeTenantContext('cafeteria-first');
    $id = $this->postJson('/api/v1/cafeteria/menus', cafeteriaMenuInput(), $first['headers'])
        ->assertCreated()->json('data.id');
    $second = runtimeTenantContext('cafeteria-second');
    $this->getJson("/api/v1/cafeteria/menus/{$id}", $second['headers'])->assertNotFound();
});

it('M3-A19 rejects requests without tenant context', function (): void {
    runtimeTenantContext('cafeteria-no-context');
    $response = $this->getJson('/api/v1/cafeteria/menus');
    expect($response->status())->toBeGreaterThanOrEqual(400);
});

it('M3-A20 denies users without catalog permissions', function (): void {
    $runtime = runtimeTenantContext('cafeteria-denied');
    DB::table('tenant_memberships')->where('user_id', $runtime['actor']->getKey())
        ->update(['permissions' => json_encode([], JSON_THROW_ON_ERROR)]);

    $this->postJson('/api/v1/cafeteria/menus', cafeteriaMenuInput(), $runtime['headers'])
        ->assertForbidden();
});

it('filters and paginates the active campus catalog', function (): void {
    $runtime = runtimeTenantContext('cafeteria-catalog-filter');

    foreach ([
        ['name' => 'Breakfast Menu', 'status' => 'active'],
        ['name' => 'Breakfast Premium', 'status' => 'active'],
        ['name' => 'Archived Breakfast', 'status' => 'inactive'],
        ['name' => 'Lunch Menu', 'status' => 'active'],
    ] as $index => $menu) {
        $this->postJson('/api/v1/cafeteria/menus', [
            ...$menu,
            'request_key' => 'cafeteria-filter-'.$index.'-'.Str::uuid7(),
        ], $runtime['headers'])->assertCreated();
    }

    $this->getJson('/api/v1/cafeteria/menus?q=Breakfast&status=active&per_page=1&page=1', $runtime['headers'])
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.page', 1)
        ->assertJsonPath('meta.per_page', 1)
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('meta.last_page', 2);

    $this->getJson('/api/v1/cafeteria/menus?status=inactive', $runtime['headers'])
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Archived Breakfast');
});

it('denies catalog reads without the read permission', function (): void {
    $runtime = runtimeTenantContext('cafeteria-read-denied');
    DB::table('tenant_memberships')->where('user_id', $runtime['actor']->getKey())
        ->update(['permissions' => json_encode([], JSON_THROW_ON_ERROR)]);

    $this->getJson('/api/v1/cafeteria/menus', $runtime['headers'])->assertForbidden();
});
