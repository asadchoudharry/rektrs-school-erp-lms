<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Rewards\Actions\AwardPoints;
use App\Domain\Sis\Models\Enrollment;
use App\Domain\Sis\Models\Student;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(RefreshDatabase::class);

function rewardsFixture(string $label): array
{
    $f = runtimeTenantContext($label);
    $session = (string) Str::uuid7();
    DB::table('academic_sessions')->insert([
        'id' => $session, 'tenant_id' => $f['tenant_id'], 'institution_id' => $f['institution_id'],
        'campus_id' => $f['campus_id'], 'code' => '2026', 'name' => 'Synthetic Session',
        'starts_on' => '2026-08-01', 'ends_on' => '2027-06-30', 'status' => 'active',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    app(TenantContext::class)->initialize($f['tenant_id'], $f['institution_id'], $f['campus_id'], $session);
    $student = Student::query()->create([
        'institution_id' => $f['institution_id'], 'student_number' => 'TEST-1',
        'given_name' => 'Synthetic', 'admitted_on' => '2026-08-01', 'status' => 'active',
    ]);
    Enrollment::query()->create([
        'student_id' => $student->getKey(), 'campus_id' => $f['campus_id'],
        'academic_session_id' => $session, 'academic_section_id' => $f['section_id'],
        'started_on' => '2026-08-01', 'status' => 'active',
    ]);

    return [...$f, 'session' => $session, 'input' => ['student_id' => $student->getKey(), 'points' => 10, 'reason' => 'Synthetic award'],
        'headers' => [...$f['headers'], 'X-Academic-Session-ID' => $session, 'Idempotency-Key' => 'reward-test-key-0001']];
}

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


/** @param array<string, mixed> $f */
function rewardAssignTeacher(array $f, ?string $sectionId = null, string $status = 'active'): void
{
    DB::table('tenant_memberships')->where('user_id', $f['actor']->getKey())->update([
        'role_key' => 'teacher',
        'permissions' => json_encode(['rewards.points.award'], JSON_THROW_ON_ERROR),
    ]);
    $subjectId = (string) Str::uuid7();
    DB::table('subjects')->insert([
        'id' => $subjectId,
        'tenant_id' => $f['tenant_id'],
        'institution_id' => $f['institution_id'],
        'code' => 'REWARD-TEST',
        'name' => 'Synthetic Reward Subject',
        'subject_type' => 'theory',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('subject_offerings')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $f['tenant_id'],
        'academic_session_id' => $f['session'],
        'academic_section_id' => $sectionId ?? $f['section_id'],
        'subject_id' => $subjectId,
        'teacher_user_id' => $f['actor']->getKey(),
        'status' => $status,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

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
