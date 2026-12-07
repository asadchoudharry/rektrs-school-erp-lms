<?php

use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('starts with empty coach and achievement registers and assigns an existing active employee', function (): void {
    $tenant = runtimeTenantContext('sports-recognition');
    $base = '/api/v1/sports/';
    $headers = [...$tenant['headers'], 'Idempotency-Key' => 'sports-recognition-001'];

    $this->getJson($base.'team-coaches', $headers)->assertOk()->assertJsonPath('meta.total', 0);
    $this->getJson($base.'achievements', $headers)->assertOk()->assertJsonPath('meta.total', 0);

    $sport = $this->postJson($base.'sports', ['name' => 'Athletics'], $headers)->assertCreated()->json('data.id');
    $team = $this->postJson($base.'teams', ['name' => 'Track squad', 'sport_id' => $sport], $headers)->assertCreated()->json('data.id');
    $employee = (string) Str::uuid7();
    activateTestTenantContext($tenant);
    DB::table('employees')->insert([
        'id' => $employee,
        'tenant_id' => $tenant['tenant_id'],
        'institution_id' => $tenant['institution_id'],
        'campus_id' => $tenant['campus_id'],
        'employee_number' => 'SPORT-COACH-001',
        'display_name' => 'Synthetic Coach',
        'department_code' => 'SPORTS',
        'designation_code' => 'COACH',
        'employment_type' => 'full_time',
        'status' => 'active',
        'joined_on' => '2026-08-01',
        'metadata' => json_encode([], JSON_THROW_ON_ERROR),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $coachPayload = ['team_id' => $team, 'employee_id' => $employee, 'role' => 'head'];
    $this->postJson($base.'team-coaches', [...$coachPayload, 'role' => 'unknown'], $headers)->assertUnprocessable();
    $coach = $this->postJson($base.'team-coaches', $coachPayload, $headers)->assertCreated()->json('data.id');
    $this->postJson($base.'team-coaches', $coachPayload, $headers)->assertOk()->assertJsonPath('data.id', $coach)->assertJsonPath('meta.replayed', true);
    $this->getJson($base.'team-coaches/'.$coach, $headers)->assertOk()->assertJsonPath('data.role', 'head');
    $this->postJson($base.'team-coaches', ['team_id' => $team, 'employee_id' => $employee, 'role' => 'assistant'], [...$headers, 'Idempotency-Key' => 'sports-recognition-002'])->assertUnprocessable();

    $time = ['starts_at' => '2026-12-12T09:00:00+05:00', 'ends_at' => '2026-12-12T10:00:00+05:00'];
    $event = $this->postJson($base.'sporting-events', ['name' => 'Annual athletics', 'sport_id' => $sport, ...$time], $headers)->assertCreated()->json('data.id');
    $competition = $this->postJson($base.'competitions', ['name' => 'District meet', 'sporting_event_id' => $event, 'team_id' => $team], $headers)->assertCreated()->json('data.id');
    $achievementPayload = ['competition_id' => $competition, 'name' => 'Champions', 'year' => 2026, 'medal' => 'gold'];
    $this->postJson($base.'achievements', [...$achievementPayload, 'year' => 2101], $headers)->assertUnprocessable();
    $this->postJson($base.'achievements', [...$achievementPayload, 'year' => 1899], $headers)->assertUnprocessable();
    $achievement = $this->postJson($base.'achievements', $achievementPayload, $headers)->assertCreated()->json('data.id');
    $this->postJson($base.'achievements', $achievementPayload, $headers)->assertOk()->assertJsonPath('data.id', $achievement)->assertJsonPath('meta.replayed', true);
    $this->getJson($base.'achievements/'.$achievement, $headers)->assertOk()->assertJsonPath('data.medal', 'gold');

    activateTestTenantContext($tenant);
    expect(DB::table('team_coach_assignments')->count())->toBe(1)
        ->and(DB::table('sport_achievements')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'sports.team-coaches.created')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'sports.achievements.created')->count())->toBe(1);
});

it('rejects inactive or foreign employees and competitions from another sport', function (): void {
    $a = runtimeTenantContext('sports-recognition-a');
    $headersA = [...$a['headers'], 'Idempotency-Key' => 'sports-recognition-a'];
    $sportA = $this->postJson('/api/v1/sports/sports', ['name' => 'Football'], $headersA)->assertCreated()->json('data.id');
    $teamA = $this->postJson('/api/v1/sports/teams', ['name' => 'First XI', 'sport_id' => $sportA], $headersA)->assertCreated()->json('data.id');
    $time = ['starts_at' => '2026-12-12T09:00:00+05:00', 'ends_at' => '2026-12-12T10:00:00+05:00'];
    $eventA = $this->postJson('/api/v1/sports/sporting-events', ['name' => 'Cup A', 'sport_id' => $sportA, ...$time], $headersA)->assertCreated()->json('data.id');
    $competitionA = $this->postJson('/api/v1/sports/competitions', ['name' => 'Final A', 'sporting_event_id' => $eventA, 'team_id' => $teamA], $headersA)->assertCreated()->json('data.id');

    $b = runtimeTenantContext('sports-recognition-b');
    $headersB = [...$b['headers'], 'Idempotency-Key' => 'sports-recognition-b'];
    $sportB = $this->postJson('/api/v1/sports/sports', ['name' => 'Cricket'], $headersB)->assertCreated()->json('data.id');
    $teamB = $this->postJson('/api/v1/sports/teams', ['name' => 'Second XI', 'sport_id' => $sportB], $headersB)->assertCreated()->json('data.id');
    $employee = (string) Str::uuid7();
    activateTestTenantContext($b);
    DB::table('employees')->insert([
        'id' => $employee,
        'tenant_id' => $b['tenant_id'],
        'institution_id' => $b['institution_id'],
        'campus_id' => $b['campus_id'],
        'employee_number' => 'SPORT-COACH-002',
        'display_name' => 'Inactive Synthetic Coach',
        'department_code' => 'SPORTS',
        'designation_code' => 'COACH',
        'employment_type' => 'full_time',
        'status' => 'onboarding',
        'joined_on' => '2026-08-01',
        'metadata' => json_encode([], JSON_THROW_ON_ERROR),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $this->postJson('/api/v1/sports/team-coaches', ['team_id' => $teamB, 'employee_id' => $employee, 'role' => 'head'], $headersB)->assertUnprocessable();
    $this->postJson('/api/v1/sports/team-coaches', ['team_id' => $teamB, 'employee_id' => (string) Str::uuid7(), 'role' => 'head'], [...$headersB, 'Idempotency-Key' => 'sports-recognition-c'])->assertUnprocessable();
    $this->postJson('/api/v1/sports/achievements', ['competition_id' => $competitionA, 'name' => 'Foreign cup', 'year' => 2026, 'medal' => 'gold'], $headersB)->assertUnprocessable();
    app(PostgresTenantScope::class)->clear();
    expect(DB::table('sport_achievements')->count())->toBe(0);
});
