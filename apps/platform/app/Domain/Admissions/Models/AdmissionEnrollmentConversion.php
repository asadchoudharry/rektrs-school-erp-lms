<?php

namespace App\Domain\Admissions\Models;

use App\Domain\Shared\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class AdmissionEnrollmentConversion extends TenantModel
{
    protected function casts(): array
    {
        return [
            'converted_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<AdmissionApplication, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(AdmissionApplication::class, 'admission_application_id');
    }
}
