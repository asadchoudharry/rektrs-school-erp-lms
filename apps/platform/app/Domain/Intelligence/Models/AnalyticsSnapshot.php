<?php

namespace App\Domain\Intelligence\Models;

use App\Domain\Shared\Models\TenantModel;

final class AnalyticsSnapshot extends TenantModel
{
    protected function casts(): array
    {
        return [
            'window_starts_at' => 'immutable_datetime',
            'window_ends_at' => 'immutable_datetime',
            'computed_at' => 'immutable_datetime',
        ];
    }
}
