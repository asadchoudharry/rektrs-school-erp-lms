<?php

namespace App\Domain\Sis\Models;

use App\Domain\Shared\Models\TenantModel;

final class StudentEnrollmentReceipt extends TenantModel
{
    protected function casts(): array
    {
        return [
            'enrolled_at' => 'immutable_datetime',
        ];
    }
}
