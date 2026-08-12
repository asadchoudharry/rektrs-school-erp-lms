<?php

namespace App\Domain\Operations\Models;

use App\Domain\Shared\Models\TenantModel;

final class ProcurementRequisition extends TenantModel
{
    protected function casts(): array
    {
        return [
            'lines' => 'array',
            'approved_at' => 'immutable_datetime',
        ];
    }
}
