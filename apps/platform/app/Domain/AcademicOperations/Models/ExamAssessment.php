<?php

namespace App\Domain\AcademicOperations\Models;

use App\Domain\Shared\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ExamAssessment extends TenantModel
{
    protected function casts(): array
    {
        return [
            'maximum_marks_scaled' => 'integer',
            'pass_marks_scaled' => 'integer',
            'weight_basis_points' => 'integer',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
        ];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }
}
