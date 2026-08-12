<?php

namespace App\Domain\Learning\Models;

use App\Domain\Shared\Models\TenantModel;

final class LearningDiscussionModerationEvent extends TenantModel
{
    protected function casts(): array
    {
        return ['moderated_at' => 'immutable_datetime'];
    }
}
