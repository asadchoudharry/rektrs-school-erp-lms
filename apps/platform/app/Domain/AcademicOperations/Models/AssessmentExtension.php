<?php

namespace App\Domain\AcademicOperations\Models;

use App\Domain\Shared\Models\TenantModel;

final class AssessmentExtension extends TenantModel
{
    protected function casts(): array
    {
        return [
            'configuration' => 'array',
            'version' => 'integer',
        ];
    }
}
