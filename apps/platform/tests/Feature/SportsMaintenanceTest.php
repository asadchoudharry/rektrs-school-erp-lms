<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('renames a sport with optimistic locking and immutable edit replay', function (): void {
    $c = runtimeTenantContext('sport-maintenance');
    $base = '/api/v1/sports/sports';
    $h = [...$c['headers'], 'Idempotency-Key' => 'sport-maintenance-create'];
    $id = $this->postJson($base, ['name' => 'Football'], $h)->assertCreated()->json('data.id');
    $this->getJson($base.'/'.$id, $h)->assertOk()->assertJsonPath('data.version', 1);
    $edit = [...$h, 'Idempotency-Key' => 'sport-maintenance-edit-one'];
    $payload = ['name' => 'Association football', 'version' => 1];
    $this->patchJson($base.'/'.$id, $payload, $edit)->assertOk()->assertJsonPath('data.version', 2);
    $next = [...$h, 'Idempotency-Key' => 'sport-maintenance-edit-two'];
    $this->patchJson($base.'/'.$id, ['name' => 'Soccer', 'version' => 1], $next)->assertConflict();
    $this->patchJson($base.'/'.$id, ['name' => 'Soccer', 'version' => 2], $next)->assertOk()->assertJsonPath('data.version', 3);
    $this->patchJson($base.'/'.$id, $payload, $edit)->assertOk()
        ->assertJsonPath('data.name', 'Association football')->assertJsonPath('data.version', 2)->assertJsonPath('meta.replayed', true);
    $this->patchJson($base.'/'.$id, [...$payload, 'name' => 'Changed replay'], $edit)->assertUnprocessable();
    $this->getJson($base.'/'.$id, $h)->assertOk()->assertJsonPath('data.name', 'Soccer');
    activateTestTenantContext($c);
    expect(DB::table('sport_edit_receipts')->count())->toBe(2)
        ->and(DB::table('audit_events')->where('action', 'sports.sports.updated')->count())->toBe(2);
});

it('rejects foreign edits and enforces the separate sports update permission', function (): void {
    $a = runtimeTenantContext('sport-maintenance-a');
    $base = '/api/v1/sports/sports';
    $ha = [...$a['headers'], 'Idempotency-Key' => 'sport-maintenance-a'];
    $id = $this->postJson($base, ['name' => 'Cricket'], $ha)->assertCreated()->json('data.id');
    $b = runtimeTenantContext('sport-maintenance-b');
    $hb = [...$b['headers'], 'Idempotency-Key' => 'sport-maintenance-b'];
    $this->patchJson($base.'/'.$id, ['name' => 'Foreign', 'version' => 1], $hb)->assertNotFound();
    $local = $this->postJson($base, ['name' => 'Tennis'], $hb)->assertCreated()->json('data.id');
    activateTestTenantContext($b);
    DB::table('tenant_memberships')->where('user_id', $b['actor']->getKey())->update(['permissions' => json_encode(['sports.registers.read', 'sports.registers.create'], JSON_THROW_ON_ERROR)]);
    $this->patchJson($base.'/'.$local, ['name' => 'Denied', 'version' => 1], $hb)->assertForbidden();
});
