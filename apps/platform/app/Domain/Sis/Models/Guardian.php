<?php

namespace App\Domain\Sis\Models;

use App\Domain\Shared\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

final class Guardian extends TenantModel
{
    protected function casts(): array
    {
        return [
            'email_ciphertext' => 'encrypted',
            'phone_ciphertext' => 'encrypted',
        ];
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'student_guardians')
            ->withPivot([
                'relationship',
                'is_primary',
                'has_financial_responsibility',
                'can_pick_up',
            ]);
    }
}
