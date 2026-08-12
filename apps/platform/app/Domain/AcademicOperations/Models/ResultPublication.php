<?php

namespace App\Domain\AcademicOperations\Models;

use App\Domain\Shared\Models\TenantModel;

final class ResultPublication extends TenantModel
{
    protected function casts(): array
    {
        return [
            'delivery_channels' => 'array',
            'requires_acknowledgement' => 'boolean',
            'scheduled_for' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
        ];
    }
}
