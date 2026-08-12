<?php

namespace App\Domain\AcademicOperations\Models;

use App\Domain\Shared\Models\TenantModel;

final class AssessmentResult extends TenantModel
{
    protected function casts(): array
    {
        return [
            'marks_scaled' => 'integer',
            'percentage_basis_points' => 'integer',
            'grade_points_scaled' => 'integer',
            'version' => 'integer',
            'entered_at' => 'immutable_datetime',
        ];
    }
}
