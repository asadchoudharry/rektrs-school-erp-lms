<?php

namespace App\Domain\Finance\Models;

use App\Domain\Shared\Models\TenantModel;

final class FinanceAccountingPeriod extends TenantModel
{
    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'control_evidence' => 'array',
            'close_requested_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
        ];
    }
}
