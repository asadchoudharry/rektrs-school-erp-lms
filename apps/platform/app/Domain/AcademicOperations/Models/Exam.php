<?php

namespace App\Domain\AcademicOperations\Models;

use App\Domain\Shared\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Exam extends TenantModel
{
    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'setup_version' => 'integer',
            'registration_locked_at' => 'immutable_datetime',
            'marks_locked_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
        ];
    }

    public function assessments(): HasMany
    {
        return $this->hasMany(ExamAssessment::class);
    }
}
