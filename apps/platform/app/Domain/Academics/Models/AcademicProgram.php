<?php

namespace App\Domain\Academics\Models;

use App\Domain\Shared\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class AcademicProgram extends TenantModel
{
    /** @return HasMany<AcademicClass, $this> */
    public function classes(): HasMany
    {
        return $this->hasMany(AcademicClass::class, 'academic_program_id');
    }
}
