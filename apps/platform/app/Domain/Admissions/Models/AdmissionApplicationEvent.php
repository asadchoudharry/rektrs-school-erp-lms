<?php

namespace App\Domain\Admissions\Models;

use App\Domain\Shared\Models\TenantModel;

final class AdmissionApplicationEvent extends TenantModel
{
    protected function casts(): array
    {
        return [
            'evidence' => 'array',
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
