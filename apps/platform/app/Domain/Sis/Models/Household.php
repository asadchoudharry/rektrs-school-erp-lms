<?php

namespace App\Domain\Sis\Models;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Shared\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string|null $institution_id
 */
final class Household extends TenantModel
{
    protected static function booted(): void
    {
        parent::booted();

        static::creating(function (self $household): void {
            if ($household->institution_id !== null) {
                return;
            }

            $institutionId = app(TenantContext::class)->institutionId();
            if (is_string($institutionId)) {
                $household->institution_id = $institutionId;
            }
        });
    }

    /** @return HasMany<Guardian, $this> */
    public function guardians(): HasMany
    {
        return $this->hasMany(Guardian::class);
    }

    /** @return HasMany<Student, $this> */
    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }
}
