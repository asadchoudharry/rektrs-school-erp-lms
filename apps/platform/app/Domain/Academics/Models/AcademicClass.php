<?php

namespace App\Domain\Academics\Models;

use App\Domain\Shared\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class AcademicClass extends TenantModel
{
    /** @return BelongsTo<AcademicProgram, $this> */
    public function program(): BelongsTo
    {
        return $this->belongsTo(AcademicProgram::class, 'academic_program_id');
    }

    /** @return HasMany<AcademicSection, $this> */
    public function sections(): HasMany
    {
        return $this->hasMany(AcademicSection::class);
    }
}
