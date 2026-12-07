<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('creates a venue and selects it for sports events and practice schedules', function (): void {
    $tenant = runtimeTenantContext('sports-venue-selection');
    $base = '/api/v1/sports/';
    $headers = [...$tenant['headers'], 'Idempotency-Key' => 'sports-venue-selection-001'];
    $this->getJson($base.'venues', $headers)->assertOk()->assertJsonPath('meta.total', 0);
    $venue = $this->postJson($base.'venues', ['name' => 'Main Ground'], $headers)->assertCreated()->json('data.id');
    $this->postJson($base.'venues', ['name' => 'Main Ground'], $headers)->assertOk()->assertJsonPath('data.id', $venue)->assertJsonPath('meta.replayed', true);
    $this->getJson($base.'venues/'.$venue, $headers)->assertOk()->assertJsonPath('data.name', 'Main Ground');
    $this->getJson($base.'venues?name=ground', $headers)->assertOk()->assertJsonPath('meta.total', 1);
    $sport = $this->postJson($base.'sports', ['name' => 'Football'], $headers)->assertCreated()->json('data.id');
    $team = $this->postJson($base.'teams', ['name' => 'Senior XI', 'sport_id' => $sport], $headers)->assertCreated()->json('data.id');
    $time = ['starts_at' => '2026-12-12T09:00:00+05:00', 'ends_at' => '2026-12-12T10:00:00+05:00'];
    $eventPayload = ['name' => 'Sports day', 'sport_id' => $sport, 'venue_id' => $venue, ...$time];
    $event = $this->postJson($base.'sporting-events', $eventPayload, $headers)->assertCreated()->json('data.id');
    $this->postJson($base.'sporting-events', $eventPayload, $headers)->assertOk()->assertJsonPath('meta.replayed', true);
    $this->getJson($base.'sporting-events/'.$event, $headers)->assertOk()->assertJsonPath('data.venue_id', $venue);
    $practicePayload = ['team_id' => $team, 'venue_id' => $venue, ...$time];
    $practice = $this->postJson($base.'practice-schedules', $practicePayload, $headers)->assertCreated()->json('data.id');
    $this->getJson($base.'practice-schedules/'.$practice, $headers)->assertOk()->assertJsonPath('data.venue_id', $venue);
    $this->getJson($base.'practice-schedules?venue_id='.$venue, $headers)->assertOk()->assertJsonPath('meta.total', 1);
    $this->getJson($base.'sporting-events?venue_id='.$venue, $headers)->assertOk()->assertJsonPath('meta.total', 1);
    $other = [...$headers, 'Idempotency-Key' => 'sports-venue-selection-002'];
    $this->postJson($base.'sporting-events', [...$eventPayload, 'venue_id' => (string) Str::uuid7()], $other)->assertUnprocessable();
    $this->postJson($base.'venues', ['name' => 'Main Ground'], $other)->assertUnprocessable();
    activateTestTenantContext($tenant);
    expect(DB::table('sport_venues')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'sports.venues.created')->count())->toBe(1);
});

it('rejects foreign venue references while preserving optional venue compatibility', function (): void {
    $a = runtimeTenantContext('sports-venue-a');
    $base = '/api/v1/sports/';
    $ha = [...$a['headers'], 'Idempotency-Key' => 'sports-venue-a-001'];
    $venue = $this->postJson($base.'venues', ['name' => 'Foreign Ground'], $ha)->assertCreated()->json('data.id');

    $b = runtimeTenantContext('sports-venue-b');
    $hb = [...$b['headers'], 'Idempotency-Key' => 'sports-venue-b-001'];
    $sport = $this->postJson($base.'sports', ['name' => 'Cricket'], $hb)->assertCreated()->json('data.id');
    $team = $this->postJson($base.'teams', ['name' => 'First XI', 'sport_id' => $sport], $hb)->assertCreated()->json('data.id');
    $time = ['starts_at' => '2026-12-12T09:00:00+05:00', 'ends_at' => '2026-12-12T10:00:00+05:00'];
    $this->getJson($base.'venues/'.$venue, $hb)->assertNotFound();
    $this->getJson($base.'venues', $hb)->assertOk()->assertJsonPath('meta.total', 0);
    $this->postJson($base.'sporting-events', ['name' => 'Local event', 'sport_id' => $sport, 'venue_id' => $venue, ...$time], $hb)->assertUnprocessable();
    $this->postJson($base.'practice-schedules', ['team_id' => $team, 'venue_id' => $venue, ...$time], $hb)->assertUnprocessable();
    $event = $this->postJson($base.'sporting-events', ['name' => 'Local event', 'sport_id' => $sport, ...$time], $hb)->assertCreated()->json('data.id');
    $this->getJson($base.'sporting-events/'.$event, $hb)->assertOk()->assertJsonPath('data.venue_id', null);
    activateTestTenantContext($b);
    DB::table('tenant_memberships')->where('user_id', $b['actor']->getKey())->update(['permissions' => json_encode(['sports.registers.read'], JSON_THROW_ON_ERROR)]);
    $this->getJson($base.'venues', $hb)->assertOk();
    $this->postJson($base.'venues', ['name' => 'Denied'], $hb)->assertForbidden();
});
