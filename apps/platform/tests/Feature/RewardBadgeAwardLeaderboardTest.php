<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Identity\Actions\UpsertTenantRole;
use App\Domain\Rewards\Actions\AwardBadge;
use App\Domain\Rewards\Actions\AwardPoints;
use App\Domain\Rewards\Actions\CreateBadgeDefinition;
use App\Domain\Sis\Models\Enrollment;
use App\Domain\Sis\Models\Student;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('awards a badge once and records audit evidence', function (): void {
    $f = rewardsFixture('badge-award');
    $badge = app(CreateBadgeDefinition::class)->handle($f['actor'], ['name' => 'Synthetic Star', 'icon' => 'star', 'criteria' => 'Manual']);
    $input = ['student_id' => $f['input']['student_id'], 'badge_definition_id' => $badge->getKey(), 'reason' => 'Recognition'];
    $award = app(AwardBadge::class)->handle($f['actor'], $input);
    expect($award->fresh()->awarded_at->toIso8601String())->toBe($award->awarded_at->toIso8601String());
    expect(fn () => app(AwardBadge::class)->handle($f['actor'], $input))->toThrow(ValidationException::class);
    expect(DB::table('reward_badge_awards')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'rewards.badge.awarded')->count())->toBe(1);
    $this->getJson('/api/v1/rewards/badge-awards', $f['headers'])->assertOk()->assertJsonPath('data.0.attributes.badge_definition_id', $badge->getKey());
});

it('derives leaderboard totals from the point ledger', function (): void {
    $f = rewardsFixture('leaderboard');
    app(AwardPoints::class)->handle($f['actor'], $f['input'], 'leaderboard-award-key-001');
    $this->getJson('/api/v1/rewards/leaderboard', $f['headers'])->assertOk()
        ->assertJsonPath('data.0.student_id', $f['input']['student_id'])
        ->assertJsonPath('data.0.total_points', 10)->assertJsonPath('data.0.rank', 1);
    app(PostgresTenantScope::class)->activate($f['tenant_id']);
    expect(DB::table('reward_badge_awards')->count())->toBe(0);
});

it('does not borrow administrator authority from another tenant for reward writes', function (): void {
    $admin = rewardsFixture('reward-multi-admin');
    $teacher = rewardsFixture('reward-multi-teacher');
    $badge = app(CreateBadgeDefinition::class)->handle($teacher['actor'], ['name' => 'Synthetic Star', 'icon' => 'star', 'criteria' => 'Manual']);
    DB::table('tenant_memberships')->where('tenant_id', $teacher['tenant_id'])
        ->where('user_id', $teacher['actor']->getKey())->update([
            'role_key' => 'teacher',
            'permissions' => json_encode(['rewards.points.award', 'rewards.badges.award'], JSON_THROW_ON_ERROR),
        ]);

    activateTestTenantContext($admin);
    DB::table('tenant_memberships')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $admin['tenant_id'],
        'user_id' => $teacher['actor']->getKey(),
        'role_key' => 'institution_admin',
        'permissions' => json_encode(['*'], JSON_THROW_ON_ERROR),
        'status' => 'active',
        'accepted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    activateTestTenantContext($teacher);
    app(TenantContext::class)->initialize($teacher['tenant_id'], $teacher['institution_id'], $teacher['campus_id'], $teacher['session']);
    Sanctum::actingAs($teacher['actor'], ['tenant:'.$teacher['tenant_id'], 'tenant:access']);

    $this->postJson('/api/v1/rewards/point-entries', $teacher['input'], $teacher['headers'])->assertForbidden();
    $this->postJson('/api/v1/rewards/badge-awards', [
        'student_id' => $teacher['input']['student_id'],
        'badge_definition_id' => $badge->getKey(),
        'reason' => 'Recognition',
    ], $teacher['headers'])->assertForbidden();

    app(PostgresTenantScope::class)->activate($teacher['tenant_id']);
    expect(DB::table('reward_point_entries')->count())->toBe(0)
        ->and(DB::table('reward_badge_awards')->count())->toBe(0)
        ->and(DB::table('audit_events')->whereIn('action', ['rewards.points.awarded', 'rewards.badge.awarded'])->count())->toBe(0);
});

it('limits teacher leaderboard and badge award history to actively assigned learners', function (): void {
    $f = rewardsFixture('teacher-reward-aggregate-scope');
    $otherStudent = Student::query()->create([
        'institution_id' => $f['institution_id'],
        'student_number' => 'TEST-2',
        'given_name' => 'Other',
        'admitted_on' => '2026-08-01',
        'status' => 'active',
    ]);
    $assignedSection = DB::table('academic_sections')->where('id', $f['section_id'])->first();
    $otherSectionId = (string) Str::uuid7();
    DB::table('academic_sections')->insert([
        'id' => $otherSectionId,
        'tenant_id' => $f['tenant_id'],
        'campus_id' => $f['campus_id'],
        'academic_class_id' => $assignedSection->academic_class_id,
        'code' => 'OTHER',
        'name' => 'Unassigned Section',
        'capacity' => 20,
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    Enrollment::query()->create([
        'student_id' => $otherStudent->getKey(),
        'campus_id' => $f['campus_id'],
        'academic_session_id' => $f['session'],
        'academic_section_id' => $otherSectionId,
        'started_on' => '2026-08-01',
        'status' => 'active',
    ]);

    app(AwardPoints::class)->handle($f['actor'], $f['input'], 'teacher-aggregate-points-001');
    app(AwardPoints::class)->handle($f['actor'], [
        ...$f['input'],
        'student_id' => $otherStudent->getKey(),
        'points' => 40,
    ], 'teacher-aggregate-points-002');
    $badge = app(CreateBadgeDefinition::class)->handle($f['actor'], [
        'name' => 'Teacher Scope Star',
        'icon' => 'star',
        'criteria' => 'Manual recognition',
    ]);
    app(AwardBadge::class)->handle($f['actor'], [
        'student_id' => $f['input']['student_id'],
        'badge_definition_id' => $badge->getKey(),
        'reason' => 'Assigned learner',
    ]);
    app(AwardBadge::class)->handle($f['actor'], [
        'student_id' => $otherStudent->getKey(),
        'badge_definition_id' => $badge->getKey(),
        'reason' => 'Other learner',
    ]);

    rewardAssignTeacher($f);
    DB::table('tenant_memberships')->where('tenant_id', $f['tenant_id'])
        ->where('user_id', $f['actor']->getKey())->update([
            'permissions' => json_encode([
                'rewards.points.read',
                'rewards.badges.read',
                'rewards.leaderboard.read',
            ], JSON_THROW_ON_ERROR),
        ]);

    $this->getJson('/api/v1/rewards/leaderboard', $f['headers'])->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.student_id', $f['input']['student_id'])
        ->assertJsonPath('data.0.total_points', 10)
        ->assertJsonPath('meta.scope', 'teacher_assigned_students');
    $this->getJson('/api/v1/rewards/badge-awards', $f['headers'])->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.attributes.student_id', $f['input']['student_id']);
});

it('provisions the read permissions required by teacher reward award roles', function (): void {
    $f = rewardsFixture('teacher-reward-role-provision');
    $result = app(UpsertTenantRole::class)->handle($f['actor'], [
        'role_key' => 'teacher',
        'name' => 'Teacher',
        'permissions' => ['rewards.points.award'],
        'expected_version' => null,
    ]);

    expect($result['role']->permissions)->toContain(
        'rewards.points.award',
        'rewards.points.read',
        'rewards.badges.read',
        'rewards.leaderboard.read',
    )->not->toContain('*');
});
