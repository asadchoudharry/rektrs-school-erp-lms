<?php

use App\Domain\Sis\Models\Student;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Database\QueryException;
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

it('rejects direct sports writes when PostgreSQL tenant scope is absent', function (): void {
    $tenant = runtimeTenantContext('sports-rls-no-context');
    app(PostgresTenantScope::class)->clear();

    try {
        DB::transaction(function () use ($tenant): void {
            DB::table('sports')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenant['tenant_id'],
                'institution_id' => $tenant['institution_id'],
                'name' => 'Must be rejected',
                'request_key' => hash('sha256', 'sports-rls-no-context'),
                'request_checksum' => hash('sha256', 'sports-rls-no-context-payload'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
        test()->fail('PostgreSQL RLS should reject a write without tenant context.');
    } catch (QueryException) {
        // The nested transaction rolls back to its savepoint, preserving the test transaction.
    }

    expect(DB::table('sports')->count())->toBe(0);
});

it('rolls back a sports register write when its audit evidence cannot be persisted', function (): void {
    $tenant = runtimeTenantContext('sports-audit-rollback');
    $function = 'reject_sports_audit_'.str_replace('-', '', (string) Str::uuid7());
    $trigger = 'reject_sports_audit_trigger_'.str_replace('-', '', (string) Str::uuid7());

    DB::unprepared("CREATE FUNCTION {$function}() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN IF NEW.action = 'sports.sports.created' THEN RAISE EXCEPTION 'synthetic sports audit failure'; END IF; RETURN NEW; END; \$\$");
    DB::unprepared("CREATE TRIGGER {$trigger} BEFORE INSERT ON audit_events FOR EACH ROW EXECUTE FUNCTION {$function}()");

    try {
        $this->postJson('/api/v1/sports/sports', ['name' => 'Rollback probe'], [
            ...$tenant['headers'],
            'Idempotency-Key' => 'sports-audit-rollback-001',
        ])->assertServerError();

        activateTestTenantContext($tenant);
        expect(DB::table('sports')->where('name', 'Rollback probe')->count())->toBe(0)
            ->and(DB::table('audit_events')->where('action', 'sports.sports.created')->count())->toBe(0);
    } finally {
        DB::unprepared("DROP TRIGGER IF EXISTS {$trigger} ON audit_events");
        DB::unprepared("DROP FUNCTION IF EXISTS {$function}()");
    }
});

it('filters sports registers before pagination without exposing another tenant', function (): void {
    $a = runtimeTenantContext('sports-filter-a');
    $base = '/api/v1/sports/';
    $headers = [...$a['headers'], 'Idempotency-Key' => 'sports-filter-a-001'];
    $second = [...$headers, 'Idempotency-Key' => 'sports-filter-a-002'];

    $football = $this->postJson($base.'sports', ['name' => 'Football'], $headers)->assertCreated()->json('data.id');
    $basketball = $this->postJson($base.'sports', ['name' => 'Basketball'], $second)->assertCreated()->json('data.id');
    $team = $this->postJson($base.'teams', ['name' => 'Senior XI', 'sport_id' => $football], $headers)->assertCreated()->json('data.id');
    $this->postJson($base.'teams', ['name' => 'Senior Squad', 'sport_id' => $basketball], $second)->assertCreated();

    $this->getJson($base.'sports?name=BALL&per_page=1', $headers)
        ->assertOk()->assertJsonPath('meta.total', 2)->assertJsonCount(1, 'data');
    $this->getJson($base.'sports?name=%25', $headers)->assertOk()->assertJsonPath('meta.total', 0);
    $this->getJson($base.'teams?sport_id='.$football.'&name=senior', $headers)
        ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $team);
    $this->getJson($base.'teams?sport_id=invalid', $headers)->assertUnprocessable();
    $this->getJson($base.'sports?team_id='.$team, $headers)->assertUnprocessable();
    $this->getJson($base.'teams?tenant_id='.$a['tenant_id'], $headers)->assertUnprocessable();

    $b = runtimeTenantContext('sports-filter-b');
    $this->getJson($base.'teams?sport_id='.$football, $b['headers'])
        ->assertOk()->assertJsonPath('meta.total', 0);
});
