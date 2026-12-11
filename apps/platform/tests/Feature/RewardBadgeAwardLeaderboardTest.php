<?php

use App\Domain\Rewards\Actions\AwardBadge;
use App\Domain\Rewards\Actions\AwardPoints;
use App\Domain\Rewards\Actions\CreateBadgeDefinition;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
