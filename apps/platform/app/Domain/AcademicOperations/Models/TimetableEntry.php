<?php

namespace App\Domain\AcademicOperations\Models;

use App\Domain\Shared\Models\TenantModel;

final class TimetableEntry extends TenantModel
{
    protected function casts(): array
    {
        return [
            'weekday' => 'integer',
            'version' => 'integer',
        ];
    }
}
