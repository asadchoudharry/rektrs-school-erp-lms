<?php

use App\Domain\Identity\Actions\ProvisionHostelRoleProfiles;
use App\Domain\Identity\Actions\ProvisionOperationsRoleProfiles;
use App\Domain\Identity\Models\TenantRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('reports missing and drifted role profiles without rewriting tenant authority', function (): void {
    $runtime = runtimeTenantContext('operations-role-review');
    app(ProvisionHostelRoleProfiles::class)->handle($runtime['actor']);
    app(ProvisionOperationsRoleProfiles::class)->handle($runtime['actor']);
    activateTestTenantContext($runtime);

    $role = TenantRole::query()->where('role_key', 'hostel_warden')->firstOrFail();
    $role->forceFill(['permissions' => ['operations.hostel.fees.collect', 'operations.hostel.visitors.read']])->save();
    TenantRole::query()->where('role_key', 'front_office_gate_operator')->delete();

    $response = $this->getJson('/api/v1/identity/roles/operations-profiles/review', $runtime['headers'])->assertOk();
    $response->assertJsonPath('data.drift_count', 2)
        ->assertJsonFragment(['role_key' => 'hostel_warden', 'drift' => true])
        ->assertJsonFragment(['role_key' => 'front_office_gate_operator', 'exists' => false, 'drift' => true]);

    activateTestTenantContext($runtime);
    expect(TenantRole::query()->where('role_key', 'hostel_warden')->value('permissions'))
        ->toBe(['operations.hostel.fees.collect', 'operations.hostel.visitors.read'])
        ->and(TenantRole::query()->where('role_key', 'front_office_gate_operator')->exists())->toBeFalse();
});

it('requires role administration permission and scopes role review to the tenant', function (): void {
    $runtime = runtimeTenantContext('operations-role-review-access');
    $this->getJson('/api/v1/identity/roles/operations-profiles/review', $runtime['headers'])->assertOk();
    activateTestTenantContext($runtime);
    DB::table('tenant_memberships')->where('user_id', $runtime['actor']->getKey())
        ->update(['permissions' => json_encode(['operations.library.read'], JSON_THROW_ON_ERROR)]);
    $this->getJson('/api/v1/identity/roles/operations-profiles/review', $runtime['headers'])->assertForbidden();
});
