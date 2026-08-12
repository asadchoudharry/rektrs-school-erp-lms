<?php

namespace App\Domain\AcademicOperations\Models;

use App\Domain\Shared\Models\TenantModel;

final class AttendanceCorrection extends TenantModel
{
    protected function casts(): array
    {
        return [
            'approved_at' => 'immutable_datetime',
        ];
    }
}
