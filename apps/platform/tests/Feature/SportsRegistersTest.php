<?php

use App\Domain\Sis\Models\Student;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('M2-P01 starts with empty registers and supports sport and team creation and replay M2-P02 P03 P20', function (): void {
    $c = runtimeTenantContext('sports-registers');
    $base = '/api/v1/sports/';
    foreach (['sports', 'teams', 'team-memberships'] as $register) {
        $this->getJson($base.$register, $c['headers'])->assertOk()->assertJsonPath('meta.total', 0);
    }
    $headers = [...$c['headers'], 'Idempotency-Key' => 'sports-create-0001'];
    $id = $this->postJson($base.'sports', ['name' => 'Football'], $headers)->assertCreated()->json('data.id');
    $this->postJson($base.'sports', ['name' => 'Football'], $headers)->assertOk()->assertJsonPath('data.id', $id)->assertJsonPath('meta.replayed', true);
    $this->postJson($base.'sports', ['name' => 'Other'], $headers)->assertUnprocessable();
    $team = $this->postJson($base.'teams', ['name' => 'Blue', 'sport_id' => $id], $headers)->assertCreated()->json('data.id');
    $this->getJson($base.'teams/'.$team, $c['headers'])->assertOk()->assertJsonPath('data.sport_id', $id);
    activateTestTenantContext($c);
    expect(DB::table('audit_events')->where('action', 'sports.sports.created')->count())->toBe(1);
});

it('M2-P04 P05 P07 P14 P15 P16 rejects foreign references and isolates raw reads', function (): void {
    $a = runtimeTenantContext('sports-a');
    $student = Student::query()->create(['institution_id' => $a['institution_id'], 'student_number' => 'SPORT-A', 'given_name' => 'Synthetic', 'admitted_on' => '2026-08-01', 'status' => 'active']);
    $id = $this->postJson('/api/v1/sports/sports', ['name' => 'Football'], [...$a['headers'], 'Idempotency-Key' => 'sports-a-0001'])->assertCreated()->json('data.id');
    $b = runtimeTenantContext('sports-b');
    expect(DB::table('sports')->count())->toBe(0);
    $h = [...$b['headers'], 'Idempotency-Key' => 'sports-b-0001'];
    $this->getJson('/api/v1/sports/sports/'.$id, $h)->assertNotFound();
    $this->postJson('/api/v1/sports/teams', ['name' => 'Blue', 'sport_id' => $id], $h)->assertUnprocessable();
    $this->postJson('/api/v1/sports/teams', ['name' => 'Blue', 'sport_id' => (string) Str::uuid7()], $h)->assertUnprocessable();
    $sport = $this->postJson('/api/v1/sports/sports', ['name' => 'Football'], $h)->assertCreated()->json('data.id');
    $team = $this->postJson('/api/v1/sports/teams', ['name' => 'Blue', 'sport_id' => $sport], $h)->assertCreated()->json('data.id');
    $this->postJson('/api/v1/sports/team-memberships', ['team_id' => $team, 'student_id' => $student->getKey()], $h)->assertUnprocessable();
    app(PostgresTenantScope::class)->clear();
    expect(DB::table('sports')->count())->toBe(0);
});

it('M2-P06 P08 P17 assigns active students once and rejects duplicates atomically', function (): void {
    $c = runtimeTenantContext('sports-members');
    $student = Student::query()->create(['institution_id' => $c['institution_id'], 'student_number' => 'SPORT-M', 'given_name' => 'Synthetic', 'admitted_on' => '2026-08-01', 'status' => 'active']);
    $h = [...$c['headers'], 'Idempotency-Key' => 'sports-member-0001'];
    $sport = $this->postJson('/api/v1/sports/sports', ['name' => 'Football'], $h)->assertCreated()->json('data.id');
    $team = $this->postJson('/api/v1/sports/teams', ['name' => 'Blue', 'sport_id' => $sport], $h)->assertCreated()->json('data.id');
    $payload = ['team_id' => $team, 'student_id' => $student->getKey()];
    $this->postJson('/api/v1/sports/team-memberships', $payload, $h)->assertCreated();
    $this->postJson('/api/v1/sports/team-memberships', $payload, $h)->assertOk()->assertJsonPath('meta.replayed', true);
    $this->postJson('/api/v1/sports/team-memberships', $payload, [...$h, 'Idempotency-Key' => 'sports-member-0002'])->assertUnprocessable();
    activateTestTenantContext($c);
    expect(DB::table('team_memberships')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'sports.team-memberships.created')->count())->toBe(1);
});

it('M2-P12 P13 denies users without register permissions', function (): void {
    $c = runtimeTenantContext('sports-denied');
    DB::table('tenant_memberships')->where('user_id', $c['actor']->getKey())->update(['permissions' => json_encode(['sis.students.read'], JSON_THROW_ON_ERROR)]);
    $this->getJson('/api/v1/sports/sports', $c['headers'])->assertForbidden();
    $this->postJson('/api/v1/sports/sports', ['name' => 'Football'], [...$c['headers'], 'Idempotency-Key' => 'sports-denied-0001'])->assertForbidden();
});
