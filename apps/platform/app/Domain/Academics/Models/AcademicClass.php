<?php

namespace App\Domain\Academics\Models;

use App\Domain\Shared\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class AcademicClass extends TenantModel
{
    public function program(): BelongsTo
    {
        return $this->belongsTo(AcademicProgram::class, 'academic_program_id');
    }

    public function sections(): HasMany
    {
        return $this->hasMany(AcademicSection::class);
    }
}
