<?php

use App\Domain\Identity\Models\TenantRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('provisions operations role profiles without granting unrelated authority or changing memberships', function (): void {
    $runtime = runtimeTenantContext('operations-role-profiles');
    $url = '/api/v1/identity/roles/operations-profiles';
    $this->postJson($url, [], $runtime['headers'])->assertOk()
        ->assertJsonPath('data.front_office_call_operator.created', true)
        ->assertJsonPath('data.library_category_manager.created', true)
        ->assertJsonPath('data.sports_register_manager.created', true);
    $this->postJson($url, [], $runtime['headers'])->assertOk()
        ->assertJsonPath('data.front_office_call_operator.created', false)
        ->assertJsonPath('data.library_category_manager.created', false)
        ->assertJsonPath('data.sports_register_manager.created', false);

    activateTestTenantContext($runtime);
    $calls = TenantRole::query()->where('role_key', 'front_office_call_operator')->firstOrFail();
    $library = TenantRole::query()->where('role_key', 'library_category_manager')->firstOrFail();
    $sports = TenantRole::query()->where('role_key', 'sports_register_manager')->firstOrFail();
    expect($calls->permissions)->toBe(['operations.front_office.calls.read', 'operations.front_office.calls.register'])
        ->and($library->permissions)->toBe(['operations.library.categories.manage', 'operations.library.read'])
        ->and($sports->permissions)->toBe(['sports.registers.create', 'sports.registers.delete', 'sports.registers.read', 'sports.registers.update'])
        ->and($sports->is_system)->toBeTrue()
        ->and($calls->is_system)->toBeTrue()
        ->and($library->is_system)->toBeTrue()
        ->and(DB::table('audit_events')->where('action', 'identity.roles.operations_profile_provisioned')->count())->toBe(4);

    $gate = TenantRole::query()->where('role_key', 'front_office_gate_operator')->firstOrFail();
    expect($gate->permissions)->toBe(['operations.front_office.read', 'operations.front_office.visits.register', 'operations.front_office.visits.transition']);

    $membership = DB::table('tenant_memberships')->where('user_id', $runtime['actor']->getKey());
    $membership->update(['permissions' => json_encode($calls->permissions, JSON_THROW_ON_ERROR)]);
    $this->getJson('/api/v1/operations/front-office/calls', $runtime['headers'])->assertOk();
    $this->postJson('/api/v1/operations/library-categories', ['name' => 'Forbidden'], $runtime['headers'])->assertForbidden();
    $this->postJson($url, [], $runtime['headers'])->assertForbidden();

    activateTestTenantContext($runtime);
    $membership->update(['permissions' => json_encode($library->permissions, JSON_THROW_ON_ERROR)]);
    $this->getJson('/api/v1/operations/library-categories', $runtime['headers'])->assertOk();
    $this->postJson('/api/v1/operations/library-categories', ['name' => 'Science'], $runtime['headers'])->assertSuccessful();
    $this->getJson('/api/v1/operations/front-office/calls', $runtime['headers'])->assertForbidden();

    activateTestTenantContext($runtime);
    $membership->update(['permissions' => json_encode($gate->permissions, JSON_THROW_ON_ERROR)]);
    $this->getJson('/api/v1/operations/front-office/gate-passes', $runtime['headers'])->assertOk();
    $this->getJson('/api/v1/operations/front-office/calls', $runtime['headers'])->assertForbidden();
    $this->postJson('/api/v1/operations/library-categories', ['name' => 'Forbidden'], $runtime['headers'])->assertForbidden();
});

it('isolates role provisioning between tenants', function (): void {
    $first = runtimeTenantContext('operations-role-first');
    $url = '/api/v1/identity/roles/operations-profiles';
    $this->postJson($url, [], $first['headers'])->assertOk();
    $second = runtimeTenantContext('operations-role-second');
    expect(TenantRole::query()->where('role_key', 'library_category_manager')->exists())->toBeFalse();
    $this->postJson($url, [], $second['headers'])->assertOk()
        ->assertJsonPath('data.library_category_manager.created', true);
});
