<?php

use App\Contracts\Tenancy\TenantContext;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function cafeteriaMenuInput(): array
{
    return [
        'name' => 'Lunch Menu',
        'request_key' => (string) Str::uuid7(),
        'status' => 'active',
    ];
}

it('M3-A01 starts with an empty cafeteria catalog', function (): void {
    $runtime = runtimeTenantContext('cafeteria-empty');

    foreach (['menus', 'menu-items', 'meal-plans'] as $resource) {
        $this->getJson("/api/v1/cafeteria/{$resource}", $runtime['headers'])
            ->assertOk()->assertJsonCount(0, 'data');
    }
});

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

it('M3-A16 hides records belonging to other tenants', function (): void {
    $first = runtimeTenantContext('cafeteria-first');
    $id = $this->postJson('/api/v1/cafeteria/menus', cafeteriaMenuInput(), $first['headers'])
        ->assertCreated()->json('data.id');
    $second = runtimeTenantContext('cafeteria-second');
    $this->getJson("/api/v1/cafeteria/menus/{$id}", $second['headers'])->assertNotFound();
});

it('M3-A17 rejects supplied tenant ownership', function (): void {
    $runtime = runtimeTenantContext('cafeteria-ownership');
    $this->postJson('/api/v1/cafeteria/menus', [
        ...cafeteriaMenuInput(),
        'tenant_id' => (string) Str::uuid7(),
    ], $runtime['headers'])->assertUnprocessable()->assertJsonValidationErrors('tenant_id');
});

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
