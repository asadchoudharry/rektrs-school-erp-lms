<?php

namespace App\Domain\Academics\Models;

use App\Domain\Shared\Models\TenantModel;
use App\Domain\Sis\Models\Enrollment;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int|null $capacity
 * @property int $active_enrollments_count
 */
final class AcademicSection extends TenantModel
{
    /** @return BelongsTo<AcademicClass, $this> */
    public function academicClass(): BelongsTo
    {
        return $this->belongsTo(AcademicClass::class);
    }

    /** @return HasMany<Enrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }
}
