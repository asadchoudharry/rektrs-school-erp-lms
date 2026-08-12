<?php

namespace App\Domain\AcademicOperations\Models;

use App\Domain\Shared\Models\TenantModel;

final class GradeScale extends TenantModel
{
    protected function casts(): array
    {
        return [
            'bands' => 'array',
            'is_default' => 'boolean',
        ];
    }
}
