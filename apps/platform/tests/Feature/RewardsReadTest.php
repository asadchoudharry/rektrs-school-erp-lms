<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Identity\Actions\AssignTenantRole;
use App\Domain\Identity\Actions\UpsertTenantRole;
use App\Domain\Identity\Models\TenantMembership;
use App\Domain\Rewards\Actions\AwardPoints;
use App\Domain\Rewards\Models\RewardBadgeDefinition;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function rewardReadBadge(array $f, string $name, string $icon = 'medal'): RewardBadgeDefinition
{
    return RewardBadgeDefinition::query()->create([
        'institution_id' => $f['institution_id'], 'name' => $name,
        'icon' => $icon, 'criteria' => 'Synthetic criteria',
    ]);
}

it('lists empty rewards and badge collections without seed data', function (): void {
    $f = rewardsFixture('read-empty');
    foreach (['point-entries', 'badge-definitions'] as $resource) {
        $this->getJson('/api/v1/rewards/'.$resource, $f['headers'])
            ->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 0);
    }
});

it('filters paginates and reads points without exposing replay evidence', function (): void {
    $f = rewardsFixture('read-points');
    $first = app(AwardPoints::class)->handle($f['actor'], $f['input'], 'read-points-key-0001')['entry'];
    app(AwardPoints::class)->handle($f['actor'], $f['input'], 'read-points-key-0002');
    $url = '/api/v1/rewards/point-entries';
    $this->getJson($url.'?per_page=1&student_id='.$f['input']['student_id'], $f['headers'])
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 2);
    $this->getJson($url.'?student_id='.Str::uuid7(), $f['headers'])
        ->assertOk()->assertJsonCount(0, 'data');
    $this->getJson($url.'/'.$first->getKey(), $f['headers'])
        ->assertOk()->assertJsonPath('data.attributes.points_delta', 10)
        ->assertJsonMissingPath('data.attributes.request_key_hash')
        ->assertJsonMissingPath('data.attributes.request_fingerprint');
    $this->getJson($url.'?per_page=101', $f['headers'])->assertUnprocessable();
});

it('filters paginates and reads institution badge definitions', function (): void {
    $f = rewardsFixture('read-badges');
    $badge = rewardReadBadge($f, 'Synthetic Alpha');
    rewardReadBadge($f, 'Synthetic Beta', 'star');
    $url = '/api/v1/rewards/badge-definitions';
    $this->getJson($url.'?per_page=1', $f['headers'])->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 2);
    $this->getJson($url.'?icon=medal&q=Alpha', $f['headers'])->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $badge->getKey());
    $this->getJson($url.'/'.$badge->getKey(), $f['headers'])->assertOk()
        ->assertJsonPath('data.attributes.criteria', 'Synthetic criteria');
    $this->getJson($url.'?icon=unknown', $f['headers'])->assertUnprocessable();
});

it('denies lists and individual records without read permissions', function (): void {
    $f = rewardsFixture('read-denied');
    $badge = rewardReadBadge($f, 'Synthetic Badge');
    $entry = app(AwardPoints::class)->handle($f['actor'], $f['input'], 'read-denied-key-0001')['entry'];
    DB::table('tenant_memberships')->where('user_id', $f['actor']->getKey())->update(['permissions' => '[]']);
    foreach (['point-entries', 'point-entries/'.$entry->getKey(), 'badge-definitions', 'badge-definitions/'.$badge->getKey()] as $resource) {
        $this->getJson('/api/v1/rewards/'.$resource, $f['headers'])->assertForbidden();
    }
});

it('does not disclose another tenant rewards or badge records', function (): void {
    $a = rewardsFixture('read-tenant-a');
    $badge = rewardReadBadge($a, 'Synthetic Foreign');
    $entry = app(AwardPoints::class)->handle($a['actor'], $a['input'], 'read-foreign-key-001')['entry'];
    $b = rewardsFixture('read-tenant-b');
    foreach (['point-entries', 'badge-definitions'] as $resource) {
        $this->getJson('/api/v1/rewards/'.$resource, $b['headers'])->assertOk()->assertJsonCount(0, 'data');
    }
    $this->getJson('/api/v1/rewards/point-entries/'.$entry->getKey(), $b['headers'])->assertNotFound();
    $this->getJson('/api/v1/rewards/badge-definitions/'.$badge->getKey(), $b['headers'])->assertNotFound();
    app(PostgresTenantScope::class)->activate($b['tenant_id']);
    expect(DB::table('reward_badge_definitions')->count())->toBe(0);
    app(PostgresTenantScope::class)->clear();
    app(TenantContext::class)->clear();
    expect(DB::table('reward_badge_definitions')->count())->toBe(0);
    $flags = DB::selectOne("SELECT relrowsecurity, relforcerowsecurity FROM pg_class WHERE oid = 'reward_badge_definitions'::regclass");
    expect($flags->relrowsecurity)->toBeTrue()->and($flags->relforcerowsecurity)->toBeTrue();
});

it('rejects missing session and forged institution contexts', function (): void {
    $f = rewardsFixture('read-context');
    $headers = $f['headers'];
    unset($headers['X-Academic-Session-ID']);
    $this->getJson('/api/v1/rewards/point-entries', $headers)->assertUnprocessable();
    $this->getJson('/api/v1/rewards/badge-definitions', [...$f['headers'], 'X-Institution-ID' => (string) Str::uuid7()])
        ->assertUnprocessable();
});

it('rejects a badge with a foreign institution even when the row tenant matches RLS', function (): void {
    $a = rewardsFixture('read-badge-fk-a');
    $b = rewardsFixture('read-badge-fk-b');

    expect(fn () => DB::transaction(fn () => DB::table('reward_badge_definitions')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $b['tenant_id'],
        'institution_id' => $a['institution_id'],
        'name' => 'Synthetic Foreign Institution',
        'icon' => 'medal',
        'criteria' => 'Synthetic criteria',
        'created_at' => now(),
        'updated_at' => now(),
    ])))->toThrow(QueryException::class, '23503');

    expect(DB::table('reward_badge_definitions')->count())->toBe(0);
});

it('scopes teacher point reads to active assigned learners and revokes detail access when assignment ends', function (): void {
    $f = rewardsFixture('teacher-reward-read');
    $entry = app(AwardPoints::class)->handle($f['actor'], $f['input'], 'teacher-read-entry-0001')['entry'];
    rewardAssignTeacher($f);
    DB::table('tenant_memberships')->where('user_id', $f['actor']->getKey())->update([
        'permissions' => json_encode(['rewards.points.read', 'rewards.badges.read', 'rewards.leaderboard.read'], JSON_THROW_ON_ERROR),
    ]);
    $url = '/api/v1/rewards/point-entries';
    $this->getJson($url, $f['headers'])->assertOk()->assertJsonCount(1, 'data');
    $this->getJson($url.'/'.$entry->getKey(), $f['headers'])->assertOk();
    app(PostgresTenantScope::class)->activate($f['tenant_id']);
    expect(DB::table('subject_offerings')->where('teacher_user_id', $f['actor']->getKey())->update(['status' => 'inactive']))->toBe(1);
    $this->getJson($url, $f['headers'])->assertOk()->assertJsonCount(0, 'data');
    $this->getJson($url.'/'.$entry->getKey(), $f['headers'])->assertNotFound();
    $this->getJson('/api/v1/rewards/leaderboard', $f['headers'])->assertOk()->assertJsonCount(0, 'data');
});

it('lists only eligible reward students and denies selection without award permission', function (): void {
    $f = rewardsFixture('teacher-reward-picker');
    rewardAssignTeacher($f);
    $url = '/api/v1/rewards/students';
    $this->getJson($url, $f['headers'])->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $f['input']['student_id'])
        ->assertJsonPath('data.0.attributes.display_name', 'Synthetic')
        ->assertJsonPath('meta.current_page', 1)
        ->assertJsonPath('meta.per_page', 25)
        ->assertJsonPath('meta.total', 1)
        ->assertJsonMissingPath('data.0.attributes.student_number')
        ->assertJsonMissingPath('data.0.attributes.given_name')
        ->assertJsonMissingPath('data.0.attributes.family_name');
    app(PostgresTenantScope::class)->activate($f['tenant_id']);
    expect(DB::table('subject_offerings')->where('teacher_user_id', $f['actor']->getKey())->update(['status' => 'inactive']))->toBe(1);
    $this->getJson($url, $f['headers'])->assertOk()->assertJsonCount(0, 'data');
    app(PostgresTenantScope::class)->activate($f['tenant_id']);
    DB::table('tenant_memberships')->where('user_id', $f['actor']->getKey())->update(['permissions' => '[]']);
    $this->getJson($url, $f['headers'])->assertForbidden();
});

it('provisions reward permissions on teacher roles without granting badge administration', function (): void {
    $f = rewardsFixture('teacher-reward-role-profile');
    DB::table('tenant_memberships')->where('user_id', $f['actor']->getKey())->update([
        'permissions' => json_encode(['identity.roles.manage'], JSON_THROW_ON_ERROR),
    ]);

    $result = app(UpsertTenantRole::class)->handle($f['actor'], [
        'role_key' => 'teacher',
        'name' => 'Teacher',
        'permissions' => ['rewards.points.award'],
        'expected_version' => null,
    ]);

    expect($result['role']->permissions)->toContain('rewards.points.award', 'rewards.points.read', 'rewards.badges.read', 'rewards.leaderboard.read')
        ->and($result['role']->permissions)->not->toContain('rewards.badges.manage');
});


it('provisions and assigns the teacher rewards role through the governed identity workflow', function (): void {
    $f = rewardsFixture('teacher-reward-role-assignment');
    DB::table('tenant_memberships')->where('user_id', $f['actor']->getKey())->update([
        'permissions' => json_encode(['identity.roles.manage', 'identity.roles.assign'], JSON_THROW_ON_ERROR),
    ]);

    $provisioned = app(UpsertTenantRole::class)->handle($f['actor'], [
        'role_key' => 'teacher',
        'name' => 'Teacher',
        'permissions' => ['rewards.points.award', 'rewards.badges.award'],
        'expected_version' => null,
    ]);

    expect($provisioned['role']->permissions)
        ->toContain('rewards.points.award', 'rewards.points.read', 'rewards.badges.award', 'rewards.badges.read', 'rewards.leaderboard.read')
        ->not->toContain('rewards.badges.manage');

    $membership = TenantMembership::query()->where('user_id', $f['actor']->getKey())->firstOrFail();
    $assigned = app(AssignTenantRole::class)->handle($f['actor'], $membership, [
        'assignment_key' => (string) Str::uuid7(),
        'role_key' => 'teacher',
        'evidence_checksum' => hash('sha256', 'synthetic teacher role assignment evidence'),
    ]);

    expect($assigned['replayed'])->toBeFalse()
        ->and($assigned['membership']->role_key)->toBe('teacher')
        ->and($assigned['membership']->status)->toBe('active')
        ->and($assigned['membership']->permissions)
        ->toContain('rewards.points.award', 'rewards.points.read', 'rewards.badges.award', 'rewards.badges.read', 'rewards.leaderboard.read')
        ->not->toContain('rewards.badges.manage');

    $subjectId = (string) Str::uuid7();
    DB::table('subjects')->insert([
        'id' => $subjectId,
        'tenant_id' => $f['tenant_id'],
        'institution_id' => $f['institution_id'],
        'code' => 'ROLE-REWARD-TEST',
        'name' => 'Synthetic Role Reward Subject',
        'subject_type' => 'theory',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('subject_offerings')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $f['tenant_id'],
        'academic_session_id' => $f['session'],
        'academic_section_id' => $f['section_id'],
        'subject_id' => $subjectId,
        'teacher_user_id' => $f['actor']->getKey(),
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->getJson('/api/v1/rewards/students?per_page=10', $f['headers'])
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $f['input']['student_id'])
        ->assertJsonPath('meta.total', 1);
});
