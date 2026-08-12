<?php

namespace App\Domain\Admissions\Models;

use App\Domain\Shared\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class AdmissionApplication extends TenantModel
{
    protected function casts(): array
    {
        return [
            'guardian_email_encrypted' => 'encrypted',
            'guardian_phone_encrypted' => 'encrypted',
            'document_checklist' => 'array',
            'duplicate_fingerprint' => 'array',
            'date_of_birth' => 'immutable_date',
            'submitted_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
        ];
    }

    public function events(): HasMany
    {
        return $this->hasMany(AdmissionApplicationEvent::class);
    }
}
