<?php

namespace App\Domain\Learning\Models;

use App\Domain\Shared\Models\TenantModel;

final class LmsLearningItem extends TenantModel
{
    protected function casts(): array
    {
        return [
            'required' => 'boolean',
            'release_at' => 'immutable_datetime',
            'metadata' => 'array',
        ];
    }
}
