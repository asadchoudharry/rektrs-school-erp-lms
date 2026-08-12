<?php

namespace App\Domain\AcademicOperations\Models;

use App\Domain\Shared\Models\TenantModel;

final class AttendanceEntry extends TenantModel
{
    protected function casts(): array
    {
        return [
            'late_minutes' => 'integer',
            'recorded_at' => 'immutable_datetime',
        ];
    }
}
