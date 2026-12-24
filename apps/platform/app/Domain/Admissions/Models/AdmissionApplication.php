<?php

namespace App\Domain\Admissions\Models;

use App\Domain\Shared\Models\TenantModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property CarbonImmutable|null $date_of_birth
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $decided_at
 * @property array<mixed> $document_checklist
 * @property array<mixed> $duplicate_fingerprint
 */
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

    /** @return HasMany<AdmissionApplicationEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(AdmissionApplicationEvent::class);
    }
}
