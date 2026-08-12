<?php

namespace App\Domain\AcademicOperations\Models;

use App\Domain\Shared\Models\TenantModel;

final class StaffAttendanceEntry extends TenantModel
{
    protected function casts(): array
    {
        return [
            'late_minutes' => 'integer',
            'worked_minutes' => 'integer',
            'recorded_at' => 'immutable_datetime',
        ];
    }
}
