<?php

namespace App\Domain\Rewards\Models;

use App\Domain\Shared\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class RewardBadgeAward extends TenantModel
{
    public const UPDATED_AT = null;

    public function badgeDefinition(): BelongsTo
    {
        return $this->belongsTo(RewardBadgeDefinition::class, 'badge_definition_id');
    }

    protected function casts(): array
    {
        return ['awarded_at' => 'immutable_datetime'];
    }
}
