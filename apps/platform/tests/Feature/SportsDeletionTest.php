<?php

use App\Domain\Sis\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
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

it('deletes all nine sports register types through authenticated routes with retained audit evidence', function (): void {
    $context = runtimeTenantContext('sports-delete-nine-registers');
    $base = '/api/v1/sports/';
    $headers = [...$context['headers'], 'Idempotency-Key' => 'sports-nine-create'];
    $create = function (string $register, array $payload) use ($base, $headers): string {
        return $this->postJson($base.$register, $payload, $headers)
            ->assertCreated()
            ->json('data.id');
    };

    $sport = $create('sports', ['name' => 'Deletion proof football']);
    $venue = $create('venues', ['name' => 'Deletion proof ground']);
    $team = $create('teams', ['name' => 'Deletion proof team', 'sport_id' => $sport]);

    activateTestTenantContext($context);
    $student = Student::query()->create([
        'institution_id' => $context['institution_id'],
        'student_number' => 'SPORT-DELETE-NINE',
        'given_name' => 'Synthetic',
        'admitted_on' => '2026-08-01',
        'status' => 'active',
    ]);
    $membership = $create('team-memberships', [
        'team_id' => $team,
        'student_id' => $student->getKey(),
    ]);

    activateTestTenantContext($context);
    $employeeId = (string) Str::uuid7();
    DB::table('employees')->insert([
        'id' => $employeeId,
        'tenant_id' => $context['tenant_id'],
        'institution_id' => $context['institution_id'],
        'campus_id' => $context['campus_id'],
        'employee_number' => 'SPORT-COACH-DELETE-NINE',
        'display_name' => 'Synthetic Sports Coach',
        'department_code' => 'SPORTS',
        'designation_code' => 'COACH',
        'employment_type' => 'permanent',
        'status' => 'active',
        'joined_on' => '2026-08-01',
        'metadata' => json_encode(new stdClass, JSON_THROW_ON_ERROR),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $coach = $create('team-coaches', [
        'team_id' => $team,
        'employee_id' => $employeeId,
        'role' => 'head',
    ]);

    $window = [
        'starts_at' => '2026-12-10T10:00:00+05:00',
        'ends_at' => '2026-12-10T11:00:00+05:00',
        'venue_id' => $venue,
    ];
    $event = $create('sporting-events', [
        'name' => 'Deletion proof event',
        'sport_id' => $sport,
        ...$window,
    ]);
    $competition = $create('competitions', [
        'name' => 'Deletion proof competition',
        'sporting_event_id' => $event,
        'team_id' => $team,
    ]);
    $practice = $create('practice-schedules', [
        'team_id' => $team,
        ...$window,
    ]);
    $achievement = $create('achievements', [
        'competition_id' => $competition,
        'name' => 'Deletion proof medal',
        'year' => 2026,
        'medal' => 'gold',
    ]);

    $delete = function (string $register, string $id, array $payload = []) use ($base, $headers): void {
        $this->deleteJson($base.$register.'/'.$id, $payload, [
            ...$headers,
            'Idempotency-Key' => 'sports-nine-delete-'.str_replace('-', '', $register),
        ])->assertOk()
            ->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.deleted', true)
            ->assertJsonPath('meta.replayed', false);
    };

    // Every parent register must refuse deletion while its active dependents exist.
    $this->deleteJson($base.'sports/'.$sport, ['version' => 1], [
        ...$headers, 'Idempotency-Key' => 'sports-nine-parent-sport',
    ])->assertConflict();
    $this->deleteJson($base.'teams/'.$team, [], [
        ...$headers, 'Idempotency-Key' => 'sports-nine-parent-team',
    ])->assertConflict();
    $this->deleteJson($base.'sporting-events/'.$event, [], [
        ...$headers, 'Idempotency-Key' => 'sports-nine-parent-event',
    ])->assertConflict();
    $this->deleteJson($base.'competitions/'.$competition, [], [
        ...$headers, 'Idempotency-Key' => 'sports-nine-parent-competition',
    ])->assertConflict();
    $this->deleteJson($base.'venues/'.$venue, [], [
        ...$headers, 'Idempotency-Key' => 'sports-nine-parent-venue',
    ])->assertConflict();

    // Delete leaves before parents; every operation traverses the authenticated API.
    $delete('achievements', $achievement);
    $delete('competitions', $competition);
    $delete('team-memberships', $membership);
    $delete('team-coaches', $coach);
    $delete('practice-schedules', $practice);
    $delete('sporting-events', $event);
    $delete('teams', $team);
    $delete('sports', $sport, ['version' => 1]);
    $delete('venues', $venue);

    $tables = [
        'sports' => ['sports', $sport],
        'teams' => ['teams', $team],
        'team-memberships' => ['team_memberships', $membership],
        'sporting-events' => ['sporting_events', $event],
        'competitions' => ['competitions', $competition],
        'practice-schedules' => ['practice_schedules', $practice],
        'team-coaches' => ['team_coach_assignments', $coach],
        'achievements' => ['sport_achievements', $achievement],
        'venues' => ['sport_venues', $venue],
    ];

    foreach ($tables as $register => [$table, $id]) {
        activateTestTenantContext($context);
        expect(DB::table($table)->where('id', $id)->value('deleted_at'))->not->toBeNull()
            ->and(DB::table('audit_events')
                ->where('action', 'sports.'.$register.'.deleted')
                ->where('aggregate_id', $id)
                ->count())->toBe(1);
        $this->getJson($base.$register.'/'.$id, $headers)->assertNotFound();
        $this->getJson($base.$register, $headers)->assertOk()->assertJsonPath('meta.total', 0);
    }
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
