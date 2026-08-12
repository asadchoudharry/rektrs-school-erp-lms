<?php

namespace App\Domain\AcademicOperations\Models;

use App\Domain\Shared\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class StaffAttendanceRegister extends TenantModel
{
    protected function casts(): array
    {
        return [
            'attendance_on' => 'immutable_date',
            'submitted_at' => 'immutable_datetime',
        ];
    }

    public function entries(): HasMany
    {
        return $this->hasMany(StaffAttendanceEntry::class);
    }
}
