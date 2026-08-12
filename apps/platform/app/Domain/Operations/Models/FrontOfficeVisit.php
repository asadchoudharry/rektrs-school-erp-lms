<?php

namespace App\Domain\Operations\Models;

use App\Domain\Shared\Models\TenantModel;

final class FrontOfficeVisit extends TenantModel
{
    protected function casts(): array
    {
        return [
            'allowed_areas' => 'array',
            'expected_at' => 'immutable_datetime',
            'checked_in_at' => 'immutable_datetime',
            'checked_out_at' => 'immutable_datetime',
            'retention_expires_at' => 'immutable_datetime',
        ];
    }
}
