<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Rewards\Actions\AwardBadge;
use App\Domain\Rewards\Actions\AwardPoints;
use App\Domain\Rewards\Actions\CreateBadgeDefinition;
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
