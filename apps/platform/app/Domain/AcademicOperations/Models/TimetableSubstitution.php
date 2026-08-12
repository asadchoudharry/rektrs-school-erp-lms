<?php

namespace App\Domain\AcademicOperations\Models;

use App\Domain\Shared\Models\TenantModel;

final class TimetableSubstitution extends TenantModel
{
    protected function casts(): array
    {
        return [
            'occurs_on' => 'immutable_date',
            'availability_snapshot' => 'array',
            'approved_at' => 'immutable_datetime',
            'rejected_at' => 'immutable_datetime',
        ];
    }
}
