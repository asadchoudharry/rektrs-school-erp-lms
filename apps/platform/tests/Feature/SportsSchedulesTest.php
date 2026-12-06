<?php

use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('M2-P09 P11 creates events competitions and practices with scoped reads and exact replay', function (): void {
    $c = runtimeTenantContext('sports-schedules');
    $base = '/api/v1/sports/';
    $h = [...$c['headers'], 'Idempotency-Key' => 'sports-schedule-0001'];
    foreach (['sporting-events', 'competitions', 'practice-schedules'] as $register) {
        $this->getJson($base.$register, $h)->assertOk()->assertJsonPath('meta.total', 0);
    }
    $sport = $this->postJson($base.'sports', ['name' => 'Football'], $h)->assertCreated()->json('data.id');
    $team = $this->postJson($base.'teams', ['name' => 'Blue', 'sport_id' => $sport], $h)->assertCreated()->json('data.id');
    $time = ['starts_at' => '2026-12-10T10:00:00+05:00', 'ends_at' => '2026-12-10T11:00:00+05:00'];
    $payload = ['name' => 'Sports day', 'sport_id' => $sport, ...$time];
    $event = $this->postJson($base.'sporting-events', $payload, $h)->assertCreated()->json('data.id');
    $this->postJson($base.'sporting-events', $payload, $h)->assertOk()->assertJsonPath('data.id', $event)->assertJsonPath('meta.replayed', true);
    $competition = $this->postJson($base.'competitions', ['name' => 'Round one', 'sporting_event_id' => $event, 'team_id' => $team], $h)->assertCreated()->json('data.id');
    $this->getJson($base.'competitions/'.$competition, $h)->assertOk()->assertJsonPath('data.sport_id', $sport);
    $practice = $this->postJson($base.'practice-schedules', ['team_id' => $team, ...$time], $h)->assertCreated()->json('data.id');
    $this->getJson($base.'practice-schedules/'.$practice, $h)->assertOk()->assertJsonPath('data.team_id', $team);
    $this->getJson($base.'sporting-events/'.$event, $h)->assertOk()->assertJsonPath('data.sport_id', $sport);
    activateTestTenantContext($c);
    foreach (['sporting-events', 'competitions', 'practice-schedules'] as $register) {
        expect(DB::table('audit_events')->where('action', 'sports.'.$register.'.created')->count())->toBe(1);
    }
});

it('M2-P10 rejects invalid windows wrong sports duplicate entries and overlapping practices', function (): void {
    $c = runtimeTenantContext('sports-schedules-invalid');
    $base = '/api/v1/sports/';
    $h = [...$c['headers'], 'Idempotency-Key' => 'sports-schedule-invalid-1'];
    $h2 = [...$h, 'Idempotency-Key' => 'sports-schedule-invalid-2'];
    $sport = $this->postJson($base.'sports', ['name' => 'Football'], $h)->assertCreated()->json('data.id');
    $other = $this->postJson($base.'sports', ['name' => 'Cricket'], $h2)->assertCreated()->json('data.id');
    $team = $this->postJson($base.'teams', ['name' => 'Blue', 'sport_id' => $sport], $h)->assertCreated()->json('data.id');
    $otherTeam = $this->postJson($base.'teams', ['name' => 'Red', 'sport_id' => $other], $h2)->assertCreated()->json('data.id');
    $time = ['starts_at' => '2026-12-10T10:00:00+05:00', 'ends_at' => '2026-12-10T11:00:00+05:00'];
    $event = $this->postJson($base.'sporting-events', ['name' => 'Sports day', 'sport_id' => $sport, ...$time], $h)->assertCreated()->json('data.id');
    $this->postJson($base.'sporting-events', ['name' => 'Invalid', 'sport_id' => $sport, ...$time, 'ends_at' => $time['starts_at']], $h2)->assertUnprocessable();
    $this->postJson($base.'competitions', ['name' => 'Round one', 'sporting_event_id' => $event, 'team_id' => $otherTeam], $h)->assertUnprocessable();
    $entry = ['name' => 'Round one', 'sporting_event_id' => $event, 'team_id' => $team];
    $this->postJson($base.'competitions', $entry, $h)->assertCreated();
    $this->postJson($base.'competitions', $entry, $h2)->assertUnprocessable();
    $this->postJson($base.'practice-schedules', ['team_id' => $team, ...$time], $h)->assertCreated();
    $this->postJson($base.'practice-schedules', ['team_id' => $team, ...$time], $h2)->assertUnprocessable();
    $this->postJson($base.'practice-schedules', ['team_id' => $team, ...$time, 'starts_at' => $time['ends_at'], 'ends_at' => '2026-12-10T12:00:00+05:00'], $h2)->assertCreated();
    activateTestTenantContext($c);
    expect(DB::table('competitions')->count())->toBe(1)
        ->and(DB::table('practice_schedules')->count())->toBe(2)
        ->and(DB::table('sporting_events')->count())->toBe(1);
});

it('isolates schedule references and reads across tenants and requires register permissions', function (): void {
    $a = runtimeTenantContext('sports-schedules-a');
    $base = '/api/v1/sports/';
    $ha = [...$a['headers'], 'Idempotency-Key' => 'sports-schedule-a'];
    $sport = $this->postJson($base.'sports', ['name' => 'Football'], $ha)->assertCreated()->json('data.id');
    $team = $this->postJson($base.'teams', ['name' => 'Blue', 'sport_id' => $sport], $ha)->assertCreated()->json('data.id');
    $time = ['starts_at' => '2026-12-10T10:00:00+05:00', 'ends_at' => '2026-12-10T11:00:00+05:00'];
    $event = $this->postJson($base.'sporting-events', ['name' => 'Sports day', 'sport_id' => $sport, ...$time], $ha)->assertCreated()->json('data.id');
    $b = runtimeTenantContext('sports-schedules-b');
    $hb = [...$b['headers'], 'Idempotency-Key' => 'sports-schedule-b'];
    expect(DB::table('sporting_events')->count())->toBe(0);
    $this->getJson($base.'sporting-events/'.$event, $hb)->assertNotFound();
    $this->postJson($base.'sporting-events', ['name' => 'Foreign', 'sport_id' => $sport, ...$time], $hb)->assertUnprocessable();
    $this->postJson($base.'practice-schedules', ['team_id' => $team, ...$time], $hb)->assertUnprocessable();
    $this->postJson($base.'competitions', ['name' => 'Foreign', 'sporting_event_id' => $event, 'team_id' => (string) Str::uuid7()], $hb)->assertUnprocessable();
    activateTestTenantContext($b);
    DB::table('tenant_memberships')->where('user_id', $b['actor']->getKey())->update(['permissions' => json_encode(['sis.students.read'], JSON_THROW_ON_ERROR)]);
    foreach (['sporting-events', 'competitions', 'practice-schedules'] as $register) {
        $this->getJson($base.$register, $hb)->assertForbidden();
        $this->postJson($base.$register, [], $hb)->assertForbidden();
    }
    app(PostgresTenantScope::class)->clear();
    expect(DB::table('sporting_events')->count())->toBe(0);
});

it('completes the sports register journey for an institution administrator and read-only coach', function (): void {
    $admin = runtimeTenantContext('sports-role-journey');
    $base = '/api/v1/sports/';
    $headers = [...$admin['headers'], 'Idempotency-Key' => 'sports-role-admin-001'];

    $sport = $this->postJson($base.'sports', ['name' => 'Athletics'], $headers)
        ->assertCreated()->json('data.id');
    $team = $this->postJson($base.'teams', ['name' => 'Track team', 'sport_id' => $sport], $headers)
        ->assertCreated()->json('data.id');
    $time = ['starts_at' => '2026-12-12T09:00:00+05:00', 'ends_at' => '2026-12-12T10:00:00+05:00'];
    $event = $this->postJson($base.'sporting-events', ['name' => 'Annual athletics', 'sport_id' => $sport, ...$time], $headers)
        ->assertCreated()->json('data.id');
    $competition = $this->postJson($base.'competitions', [
        'name' => '100 metre final',
        'sporting_event_id' => $event,
        'team_id' => $team,
    ], $headers)->assertCreated()->json('data.id');
    $practice = $this->postJson($base.'practice-schedules', ['team_id' => $team, ...$time], $headers)
        ->assertCreated()->json('data.id');

    $coach = User::query()->create([
        'name' => 'Synthetic Sports Coach',
        'email' => 'sports-coach-role@example.test',
        'password' => 'not-used-in-test',
        'platform_role' => null,
        'email_verified_at' => now(),
    ]);
    activateTestTenantContext($admin);
    DB::table('tenant_memberships')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $admin['tenant_id'],
        'user_id' => $coach->getKey(),
        'role_key' => 'sports_coach',
        'permissions' => json_encode(['sports.registers.read'], JSON_THROW_ON_ERROR),
        'status' => 'active',
        'accepted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    Sanctum::actingAs($coach, ["tenant:{$admin['tenant_id']}", 'tenant:access']);
    foreach ([
        'sports' => $sport,
        'teams' => $team,
        'sporting-events' => $event,
        'competitions' => $competition,
        'practice-schedules' => $practice,
    ] as $register => $record) {
        $this->getJson($base.$register, $admin['headers'])->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson($base.$register.'/'.$record, $admin['headers'])->assertOk();
        $this->postJson($base.$register, [], [...$admin['headers'], 'Idempotency-Key' => 'sports-coach-denied-'.$register])
            ->assertForbidden();
    }
});
