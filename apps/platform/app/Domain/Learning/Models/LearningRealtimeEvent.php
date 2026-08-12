<?php

namespace App\Domain\Learning\Models;

use App\Domain\Shared\Models\TenantModel;

final class LearningRealtimeEvent extends TenantModel
{
    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
        ];
    }
}
