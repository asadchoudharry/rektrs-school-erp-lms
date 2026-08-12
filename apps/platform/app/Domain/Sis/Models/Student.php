<?php

namespace App\Domain\Sis\Models;

use App\Domain\Shared\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Student extends TenantModel
{
    protected function casts(): array
    {
        return [
            'date_of_birth' => 'immutable_date',
            'email_ciphertext' => 'encrypted',
            'phone_ciphertext' => 'encrypted',
            'admitted_on' => 'immutable_date',
        ];
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class, 'student_guardians')
            ->withPivot([
                'relationship',
                'is_primary',
                'has_financial_responsibility',
                'can_pick_up',
            ]);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function lifecycleEvents(): HasMany
    {
        return $this->hasMany(StudentLifecycleEvent::class);
    }
}
