<?php

namespace App\Domain\Intelligence\Models;

use App\Domain\Shared\Models\TenantModel;

final class AiRuntimePolicy extends TenantModel
{
    protected function casts(): array
    {
        return [
            'circuit_open_until' => 'immutable_datetime',
            'window_starts_at' => 'immutable_datetime',
            'window_ends_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime',
        ];
    }
}
