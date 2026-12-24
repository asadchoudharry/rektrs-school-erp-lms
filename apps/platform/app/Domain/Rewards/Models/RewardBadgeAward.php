<?php

namespace App\Domain\Rewards\Models;

use App\Domain\Shared\Models\TenantModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property CarbonImmutable $awarded_at */
final class RewardBadgeAward extends TenantModel
{
    public const CREATED_AT = null;

    public const UPDATED_AT = null;

    /** @return BelongsTo<RewardBadgeDefinition, $this> */
    public function badgeDefinition(): BelongsTo
    {
        return $this->belongsTo(RewardBadgeDefinition::class, 'badge_definition_id');
    }

    protected function casts(): array
    {
        return ['awarded_at' => 'immutable_datetime'];
    }
}
