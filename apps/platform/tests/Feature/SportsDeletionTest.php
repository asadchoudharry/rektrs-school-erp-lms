<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('deletes a scoped sport exactly once and preserves its audit and tombstone', function (): void {
    $a = runtimeTenantContext('sports-delete-a');
    $base = '/api/v1/sports/sports';
    $h = [...$a['headers'], 'Idempotency-Key' => 'sports-delete-create'];
    $id = $this->postJson($base, ['name' => 'Cricket'], $h)->assertCreated()->json('data.id');
    $d = [...$h, 'Idempotency-Key' => 'sports-delete-one'];
    $this->deleteJson($base.'/'.$id, ['version' => 2], $d)->assertConflict();
    $b = runtimeTenantContext('sports-delete-b');
    $this->deleteJson($base.'/'.$id, ['version' => 1], [...$b['headers'], 'Idempotency-Key' => 'sports-delete-one'])->assertNotFound();
    activateTestTenantContext($a);
    Sanctum::actingAs($a['actor'], ['tenant:'.$a['tenant_id'], 'tenant:access']);
    $this->deleteJson($base.'/'.$id, ['version' => 1], $d)->assertOk()->assertJsonPath('meta.replayed', false);
    $this->deleteJson($base.'/'.$id, ['version' => 1], $d)->assertOk()->assertJsonPath('meta.replayed', true);
    $this->deleteJson($base.'/'.$id, ['version' => 2], $d)->assertUnprocessable();
    $this->getJson($base.'/'.$id, $h)->assertNotFound();
    $this->getJson($base, $h)->assertOk()->assertJsonPath('meta.total', 0);
    $this->postJson($base, ['name' => 'Cricket'], $h)->assertConflict();
    $this->postJson($base, ['name' => 'Cricket'], [...$h, 'Idempotency-Key' => 'sports-delete-fresh-create'])->assertUnprocessable();
    $this->deleteJson($base.'/'.$id, ['version' => 1], [...$d, 'Idempotency-Key' => 'sports-delete-other'])->assertNotFound();
    $other = $this->postJson($base, ['name' => 'Tennis'], [...$h, 'Idempotency-Key' => 'sports-delete-other-create'])->assertCreated()->json('data.id');
    $otherKey = [...$d, 'Idempotency-Key' => 'sports-delete-other'];
    $this->deleteJson($base.'/'.$other, ['version' => 1], $otherKey)->assertOk();
    $this->deleteJson($base.'/'.$id, ['version' => 1], $otherKey)->assertNotFound();
    activateTestTenantContext($a);
    expect(DB::table('sports')->where('id', $id)->value('deleted_at'))->not->toBeNull()
        ->and(DB::table('audit_events')->where('action', 'sports.sports.deleted')->where('aggregate_id', $id)->count())->toBe(1);
});

it('rejects deletion with active dependents and requires a separate delete ability', function (): void {
    $a = runtimeTenantContext('sports-delete-dependencies');
    $base = '/api/v1/sports/';
    $h = [...$a['headers'], 'Idempotency-Key' => 'sports-delete-graph'];
    $sport = $this->postJson($base.'sports', ['name' => 'Football'], $h)->assertCreated()->json('data.id');
    $team = $this->postJson($base.'teams', ['name' => 'First XI', 'sport_id' => $sport], $h)->assertCreated()->json('data.id');
    $d = [...$h, 'Idempotency-Key' => 'sports-delete-graph-command'];
    $this->deleteJson($base.'sports/'.$sport, ['version' => 1], $d)->assertConflict();
    $this->deleteJson($base.'teams/'.$team, [], $d)->assertOk();
    $this->deleteJson($base.'sports/'.$sport, ['version' => 1], $d)->assertOk();
    $this->postJson($base.'teams', ['name' => 'New XI', 'sport_id' => $sport], [...$h, 'Idempotency-Key' => 'sports-delete-new-team'])->assertUnprocessable();
    $other = $this->postJson($base.'sports', ['name' => 'Tennis'], [...$h, 'Idempotency-Key' => 'sports-delete-tennis'])->assertCreated()->json('data.id');
    activateTestTenantContext($a);
    DB::table('tenant_memberships')->where('user_id', $a['actor']->getKey())->update(['permissions' => json_encode(['sports.registers.read', 'sports.registers.create', 'sports.registers.update'], JSON_THROW_ON_ERROR)]);
    $this->deleteJson($base.'sports/'.$other, ['version' => 1], $d)->assertForbidden();
});

it('rolls back an empty tombstone schema and refuses rollback with retained evidence', function (): void {
    $migration = require database_path('migrations/2026_12_08_000100_add_sports_deletion_tombstones.php');
    $migration->down();
    expect(Schema::hasColumn('sports', 'deleted_at'))->toBeFalse();
    $migration->up();
    expect(Schema::hasColumn('sports', 'deleted_at'))->toBeTrue();

    $a = runtimeTenantContext('sports-delete-rollback');
    $base = '/api/v1/sports/sports';
    $h = [...$a['headers'], 'Idempotency-Key' => 'sports-rollback-create'];
    $id = $this->postJson($base, ['name' => 'Hockey'], $h)->assertCreated()->json('data.id');
    $this->deleteJson($base.'/'.$id, ['version' => 1], [...$h, 'Idempotency-Key' => 'sports-rollback-delete'])->assertOk();
    expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'Sports deletion evidence must be retained.');
    expect(Schema::hasColumn('sports', 'deleted_at'))->toBeTrue();
});
