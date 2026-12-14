<?php

use App\Contracts\Tenancy\TenantContext;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

require_once __DIR__.'/../Support/CafeteriaTestHelpers.php';

it('M3-A02 creates menus and menu items', function (): void {
    $runtime = runtimeTenantContext('cafeteria-menu');
    $menu = $this->postJson('/api/v1/cafeteria/menus', cafeteriaMenuInput(), $runtime['headers'])
        ->assertCreated()->json('data.id');

    $this->postJson('/api/v1/cafeteria/menu-items', [
        'name' => 'Rice',
        'menu_id' => $menu,
        'price_minor' => 15000,
        'request_key' => (string) Str::uuid7(),
    ], $runtime['headers'])->assertCreated()
        ->assertJsonPath('data.currency', 'PKR')
        ->assertJsonPath('data.price_minor', 15000);
});

it('M3-A03 rejects invalid catalog data', function (): void {
    $runtime = runtimeTenantContext('cafeteria-invalid');
    $this->postJson('/api/v1/cafeteria/menus', ['name' => ''], $runtime['headers'])
        ->assertUnprocessable()->assertJsonValidationErrors(['name', 'request_key']);
});

it('M3-A04 creates a meal plan', function (): void {
    $runtime = runtimeTenantContext('cafeteria-plan');
    $menu = $this->postJson('/api/v1/cafeteria/menus', cafeteriaMenuInput(), $runtime['headers'])
        ->assertCreated()->json('data.id');

    $this->postJson('/api/v1/cafeteria/meal-plans', [
        'menu_id' => $menu,
        'name' => 'December Lunch',
        'starts_on' => '2026-12-01',
        'ends_on' => '2026-12-31',
        'price_minor' => 300000,
        'request_key' => (string) Str::uuid7(),
    ], $runtime['headers'])->assertCreated()->assertJsonPath('data.menu_id', $menu);
});

it('M3-A17 rejects supplied tenant ownership', function (): void {
    $runtime = runtimeTenantContext('cafeteria-ownership');
    $this->postJson('/api/v1/cafeteria/menus', [
        ...cafeteriaMenuInput(),
        'tenant_id' => (string) Str::uuid7(),
    ], $runtime['headers'])->assertUnprocessable()->assertJsonValidationErrors('tenant_id');
});

it('preserves exact create replay', function (): void {
    $runtime = runtimeTenantContext('cafeteria-replay');
    $input = cafeteriaMenuInput();
    $first = $this->postJson('/api/v1/cafeteria/menus', $input, $runtime['headers'])
        ->assertCreated()->json('data.id');

    $this->postJson('/api/v1/cafeteria/menus', $input, $runtime['headers'])
        ->assertOk()->assertJsonPath('data.id', $first)->assertJsonPath('meta.replayed', true);

    $this->postJson('/api/v1/cafeteria/menus', [...$input, 'name' => 'Changed request'], $runtime['headers'])
        ->assertUnprocessable();
});

it('rejects inactive menus when creating menu items and meal plans', function (): void {
    $runtime = runtimeTenantContext('cafeteria-inactive-menu');
    $menu = $this->postJson('/api/v1/cafeteria/menus', [
        ...cafeteriaMenuInput(),
        'status' => 'inactive',
    ], $runtime['headers'])->assertCreated()->json('data.id');

    $payload = [
        'menu_id' => $menu,
        'name' => 'Unavailable reference',
        'price_minor' => 100,
        'request_key' => (string) Str::uuid7(),
    ];

    $this->postJson('/api/v1/cafeteria/menu-items', $payload, $runtime['headers'])
        ->assertUnprocessable()->assertJsonValidationErrors('menu_id');

    $this->postJson('/api/v1/cafeteria/meal-plans', [
        ...$payload,
        'starts_on' => '2026-12-01',
        'ends_on' => '2026-12-31',
    ], $runtime['headers'])->assertUnprocessable()->assertJsonValidationErrors('menu_id');
});

it('rejects tenant currencies that are not valid ISO currency codes', function (): void {
    $runtime = runtimeTenantContext('cafeteria-currency-invalid');
    DB::table('tenants')->where('id', $runtime['tenant_id'])->update(['currency' => 'US']);
    $menu = $this->postJson('/api/v1/cafeteria/menus', cafeteriaMenuInput(), $runtime['headers'])
        ->assertCreated()->json('data.id');

    $this->postJson('/api/v1/cafeteria/menu-items', [
        'menu_id' => $menu,
        'name' => 'Currency probe',
        'price_minor' => 100,
        'request_key' => (string) Str::uuid7(),
    ], $runtime['headers'])->assertUnprocessable();
});

it('rejects client supplied created_by', function (): void {
    $runtime = runtimeTenantContext('cafeteria-created-by');
    $this->postJson('/api/v1/cafeteria/menus', [
        ...cafeteriaMenuInput(),
        'created_by' => (string) Str::uuid7(),
    ], $runtime['headers'])->assertUnprocessable()->assertJsonValidationErrors('created_by');
});

it('rejects client supplied institution_id', function (): void {
    $runtime = runtimeTenantContext('cafeteria-institution-id');
    $this->postJson('/api/v1/cafeteria/menus', [
        ...cafeteriaMenuInput(),
        'institution_id' => (string) Str::uuid7(),
    ], $runtime['headers'])->assertUnprocessable()->assertJsonValidationErrors('institution_id');
});

it('rejects client supplied campus_id', function (): void {
    $runtime = runtimeTenantContext('cafeteria-campus-id');
    $this->postJson('/api/v1/cafeteria/menus', [
        ...cafeteriaMenuInput(),
        'campus_id' => (string) Str::uuid7(),
    ], $runtime['headers'])->assertUnprocessable()->assertJsonValidationErrors('campus_id');
});
