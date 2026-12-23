<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Rewards\Actions\AwardPoints;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(RefreshDatabase::class);

it('M1-T01 starts with an empty ledger', function (): void {
    runtimeTenantContext('reward-empty');
    expect(DB::table('reward_point_entries')->count())->toBe(0);
});

it('M1-T02 T03 T04 T25 records and replays the API document and rejects drift', function (): void {
    $f = rewardsFixture('reward-api');
    $url = '/api/v1/rewards/point-entries';
    $first = $this->postJson($url, $f['input'], $f['headers'])->assertCreated()
        ->assertJsonPath('data.type', 'reward_point_entries')
        ->assertJsonPath('data.attributes.student_id', $f['input']['student_id'])
        ->assertJsonPath('data.attributes.points_delta', 10)
        ->assertJsonPath('data.attributes.academic_session_id', $f['session'])
        ->assertJsonPath('data.attributes.campus_id', $f['campus_id'])
        ->assertJsonPath('data.attributes.reason', 'Synthetic award')
        ->assertJsonStructure(['data' => ['id', 'attributes' => ['created_at']]]);
    $this->postJson($url, $f['input'], $f['headers'])->assertOk()->assertExactJson($first->json());
    $this->postJson($url, [...$f['input'], 'points' => 11], $f['headers'])->assertUnprocessable();
    app(PostgresTenantScope::class)->activate($f['tenant_id']);
    expect(DB::table('reward_point_entries')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'rewards.points.awarded')->count())->toBe(1);
});

it('M1-T05 enforces duplicate-key uniqueness at the database boundary', function (): void {
    $f = rewardsFixture('reward-duplicate');
    app(AwardPoints::class)->handle($f['actor'], $f['input'], 'reward-duplicate-0001');
    $row = (array) DB::table('reward_point_entries')->first();
    $row['id'] = (string) Str::uuid7();
    expect(fn () => DB::transaction(fn () => DB::table('reward_point_entries')->insert($row)))
        ->toThrow(QueryException::class);
    expect(DB::table('reward_point_entries')->count())->toBe(1);
});

it('M1-T06 rejects unknown students', function (): void {
    $f = rewardsFixture('reward-unknown');
    $this->postJson('/api/v1/rewards/point-entries', [...$f['input'], 'student_id' => (string) Str::uuid7()], $f['headers'])->assertUnprocessable();
});

it('M1-T07 rejects cross-tenant students', function (): void {
    $a = rewardsFixture('reward-foreign');
    $b = rewardsFixture('reward-current');
    $this->postJson('/api/v1/rewards/point-entries', [...$b['input'], 'student_id' => $a['input']['student_id']], $b['headers'])->assertUnprocessable();
});

it('M1-T08 denies missing tenant context', function (): void {
    $f = rewardsFixture('reward-no-context');
    app(TenantContext::class)->clear();
    app(PostgresTenantScope::class)->clear();
    expect(fn () => app(AwardPoints::class)->handle($f['actor'], $f['input'], 'reward-no-context-001'))->toThrow(ValidationException::class);
    expect(DB::table('reward_point_entries')->count())->toBe(0);
});

it('M1-T09 denies an unauthorized actor', function (): void {
    $f = rewardsFixture('reward-denied');
    DB::table('tenant_memberships')->where('user_id', $f['actor']->getKey())->update(['permissions' => '[]']);
    $this->postJson('/api/v1/rewards/point-entries', $f['input'], $f['headers'])->assertForbidden();
});

it('M1-T21 rolls back award and audit atomically', function (): void {
    $f = rewardsFixture('reward-rollback');
    expect(fn () => DB::transaction(function () use ($f): void {
        app(AwardPoints::class)->handle($f['actor'], $f['input'], 'reward-rollback-0001');
        throw new RuntimeException('Synthetic transaction failure');
    }))->toThrow(RuntimeException::class);
    expect(DB::table('reward_point_entries')->count())->toBe(0)
        ->and(DB::table('audit_events')->where('action', 'rewards.points.awarded')->count())->toBe(0);
});

it('M1-T22 forbids ledger mutation', function (): void {
    $f = rewardsFixture('reward-immutable');
    app(AwardPoints::class)->handle($f['actor'], $f['input'], 'reward-immutable-001');
    expect(fn () => DB::transaction(fn () => DB::table('reward_point_entries')->update(['points_delta' => 1])))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => DB::table('reward_point_entries')->delete()))->toThrow(QueryException::class);
    expect(DB::table('reward_point_entries')->value('points_delta'))->toBe(10);
});

it('M1-T23 isolates direct ledger reads under forced RLS', function (): void {
    $f = rewardsFixture('reward-rls-one');
    app(AwardPoints::class)->handle($f['actor'], $f['input'], 'reward-isolation-001');
    rewardsFixture('reward-rls-two');
    expect(DB::table('reward_point_entries')->count())->toBe(0);
    $flags = DB::selectOne("SELECT relrowsecurity, relforcerowsecurity FROM pg_class WHERE oid = 'reward_point_entries'::regclass");
    expect($flags->relrowsecurity)->toBeTrue()->and($flags->relforcerowsecurity)->toBeTrue();
});

it('allows a teacher to award points only within an active assigned section', function (): void {
    $f = rewardsFixture('reward-teacher-assigned');
    rewardAssignTeacher($f);

    $result = app(AwardPoints::class)->handle($f['actor'], $f['input'], 'teacher-assigned-reward-001');

    expect($result['replayed'])->toBeFalse()
        ->and($result['entry']->student_id)->toBe($f['input']['student_id'])
        ->and($result['entry']->points_delta)->toBe(10)
        ->and(DB::table('reward_point_entries')->count())->toBe(1);
});

it('denies a teacher without an active subject assignment', function (): void {
    $f = rewardsFixture('reward-teacher-unassigned');
    DB::table('tenant_memberships')->where('user_id', $f['actor']->getKey())->update([
        'role_key' => 'teacher',
        'permissions' => json_encode(['rewards.points.award'], JSON_THROW_ON_ERROR),
    ]);

    expect(fn () => app(AwardPoints::class)->handle($f['actor'], $f['input'], 'teacher-unassigned-reward-01'))
        ->toThrow(HttpException::class);
    expect(DB::table('reward_point_entries')->count())->toBe(0);
});

it('denies a teacher assigned to a different section', function (): void {
    $f = rewardsFixture('reward-teacher-other-section');
    $otherSection = (string) Str::uuid7();
    $section = DB::table('academic_sections')->where('id', $f['section_id'])->first();
    DB::table('academic_sections')->insert([
        'id' => $otherSection,
        'tenant_id' => $f['tenant_id'],
        'campus_id' => $f['campus_id'],
        'academic_class_id' => $section->academic_class_id,
        'code' => 'OTHER',
        'name' => 'Other Section',
        'capacity' => 20,
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    rewardAssignTeacher($f, $otherSection);

    expect(fn () => app(AwardPoints::class)->handle($f['actor'], $f['input'], 'teacher-other-section-001'))
        ->toThrow(HttpException::class);
    expect(DB::table('reward_point_entries')->count())->toBe(0);
});

it('denies a teacher whose subject offering is inactive', function (): void {
    $f = rewardsFixture('reward-teacher-inactive');
    rewardAssignTeacher($f, null, 'inactive');

    expect(fn () => app(AwardPoints::class)->handle($f['actor'], $f['input'], 'teacher-inactive-reward-001'))
        ->toThrow(HttpException::class);
    expect(DB::table('reward_point_entries')->count())->toBe(0);
});

it('M1-T26 serializes the same reward idempotency identity across independent PostgreSQL connections', function (): void {
    $f = rewardsFixture('reward-independent-lock');
    $idempotencyKey = 'reward-independent-connection-0001';
    $lockIdentity = 'reward-points:'.$f['tenant_id'].':'.hash('sha256', $idempotencyKey);
    $primary = DB::connection();

    Config::set('database.connections.pgsql_rewards_concurrent', Config::get('database.connections.pgsql'));
    DB::purge('pgsql_rewards_concurrent');
    $secondary = DB::connection('pgsql_rewards_concurrent');

    $primary->beginTransaction();
    try {
        $primary->select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$lockIdentity]);
        $secondary->statement("SET lock_timeout TO '100ms'");

        expect(fn (): array => $secondary->select(
            'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
            [$lockIdentity],
        ))->toThrow(QueryException::class);
    } finally {
        $primary->rollBack();
    }

    try {
        $secondary->statement("SET lock_timeout TO '1s'");
        $secondary->transaction(fn (): array => $secondary->select(
            'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
            [$lockIdentity],
        ));
    } finally {
        DB::purge('pgsql_rewards_concurrent');
    }

    $first = app(AwardPoints::class)->handle($f['actor'], $f['input'], $idempotencyKey);
    $retry = app(AwardPoints::class)->handle($f['actor'], $f['input'], $idempotencyKey);

    expect($first['replayed'])->toBeFalse()
        ->and($retry['replayed'])->toBeTrue()
        ->and($retry['entry']->getKey())->toBe($first['entry']->getKey())
        ->and(DB::table('reward_point_entries')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'rewards.points.awarded')->count())->toBe(1);
});

it('M1-T27 rolls back the reward ledger insert when the audit write fails', function (): void {
    $f = rewardsFixture('reward-audit-failure');
    DB::unprepared(<<<'SQL'
        CREATE OR REPLACE FUNCTION reject_reward_audit_for_test() RETURNS trigger
        LANGUAGE plpgsql AS $$
        BEGIN
            IF NEW.action = 'rewards.points.awarded' THEN
                RAISE EXCEPTION 'Synthetic reward audit failure' USING ERRCODE = '23514';
            END IF;
            RETURN NEW;
        END;
        $$;
        CREATE TRIGGER reject_reward_audit_for_test
        BEFORE INSERT ON audit_events
        FOR EACH ROW EXECUTE FUNCTION reject_reward_audit_for_test();
        SQL);

    try {
        expect(fn () => app(AwardPoints::class)->handle(
            $f['actor'],
            $f['input'],
            'reward-audit-failure-key-0001',
        ))->toThrow(QueryException::class, 'Synthetic reward audit failure');

        app(PostgresTenantScope::class)->activate($f['tenant_id']);
        expect(DB::table('reward_point_entries')->count())->toBe(0)
            ->and(DB::table('audit_events')->where('action', 'rewards.points.awarded')->count())->toBe(0);
    } finally {
        DB::unprepared('DROP TRIGGER IF EXISTS reject_reward_audit_for_test ON audit_events');
        DB::unprepared('DROP FUNCTION IF EXISTS reject_reward_audit_for_test()');
    }
});

