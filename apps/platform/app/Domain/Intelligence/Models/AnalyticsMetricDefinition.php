<?php

namespace App\Domain\Intelligence\Models;

use App\Domain\Shared\Models\TenantModel;

final class AnalyticsMetricDefinition extends TenantModel
{
    protected function casts(): array
    {
        return [
            'allowed_dimensions' => 'array',
            'published_at' => 'immutable_datetime',
        ];
    }
}
