<?php

namespace App\Domain\Learning\Models;

use App\Domain\Shared\Models\TenantModel;

final class LmsAssignment extends TenantModel
{
    protected function casts(): array
    {
        return [
            'rubric' => 'array',
            'opens_at' => 'immutable_datetime',
            'due_at' => 'immutable_datetime',
        ];
    }
}
