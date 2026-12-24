<?php

use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('creates a badge definition and audits it without duplicate writes', function (): void {
    $f = runtimeTenantContext('badge-create');
    $url = '/api/v1/rewards/badge-definitions';
    $input = ['name' => 'Synthetic Badge', 'icon' => 'star', 'criteria' => 'Manual recognition'];
    $created = $this->postJson($url, $input, $f['headers'])->assertCreated()
        ->assertJsonPath('data.attributes.name', $input['name'])
        ->assertJsonPath('data.attributes.icon', 'star');
    $this->getJson($url.'/'.$created->json('data.id'), $f['headers'])->assertOk()
        ->assertJsonPath('data.attributes.criteria', $input['criteria']);
    $this->postJson($url, $input, $f['headers'])->assertUnprocessable();
    app(PostgresTenantScope::class)->activate($f['tenant_id']);
    expect(DB::table('reward_badge_definitions')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'rewards.badge.created')->count())->toBe(1);
});

it('rejects invalid badge icons and blank names', function (): void {
    $f = runtimeTenantContext('badge-invalid');
    $url = '/api/v1/rewards/badge-definitions';
    $this->postJson($url, ['name' => 'Synthetic', 'icon' => 'unknown', 'criteria' => 'Manual'], $f['headers'])->assertUnprocessable();
    $this->postJson($url, ['name' => ' ', 'icon' => 'medal', 'criteria' => 'Manual'], $f['headers'])->assertUnprocessable();
});

it('denies badge creation without management permission', function (): void {
    $f = runtimeTenantContext('badge-denied');
    DB::table('tenant_memberships')->where('user_id', $f['actor']->getKey())->update([
        'permissions' => json_encode(['rewards.badges.read'], JSON_THROW_ON_ERROR),
    ]);
    $this->postJson('/api/v1/rewards/badge-definitions', ['name' => 'Synthetic', 'icon' => 'medal', 'criteria' => 'Manual'], $f['headers'])->assertForbidden();
});

it('rejects a foreign institution even with an administrator membership', function (): void {
    $a = runtimeTenantContext('badge-foreign-a');
    $b = runtimeTenantContext('badge-foreign-b');
    $this->postJson('/api/v1/rewards/badge-definitions', ['name' => 'Synthetic', 'icon' => 'medal', 'criteria' => 'Manual'], [...$b['headers'], 'X-Institution-ID' => $a['institution_id']])->assertUnprocessable();
});
