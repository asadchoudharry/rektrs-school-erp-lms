<?php

namespace App\Domain\Academics\Models;

use App\Domain\Shared\Models\TenantModel;
use App\Domain\Sis\Models\Enrollment;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class AcademicSession extends TenantModel
{
    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'is_current' => 'boolean',
        ];
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }
}
