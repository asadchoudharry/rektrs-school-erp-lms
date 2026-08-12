<?php

namespace App\Domain\Learning\Models;

use App\Domain\Shared\Models\TenantModel;

final class LmsCourse extends TenantModel
{
    protected function casts(): array
    {
        return [
            'completion_policy' => 'array',
            'standards' => 'array',
            'published_at' => 'immutable_datetime',
        ];
    }
}
