<?php

namespace App\Domain\Learning\Models;

use App\Domain\Shared\Models\TenantModel;

final class LmsEnrollment extends TenantModel
{
    protected function casts(): array
    {
        return [
            'enrolled_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }
}
