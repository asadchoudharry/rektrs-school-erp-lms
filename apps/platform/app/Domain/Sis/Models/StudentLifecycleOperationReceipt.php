<?php

namespace App\Domain\Sis\Models;

use App\Domain\Shared\Models\TenantModel;

final class StudentLifecycleOperationReceipt extends TenantModel
{
    protected function casts(): array
    {
        return [
            'performed_at' => 'immutable_datetime',
        ];
    }
}
