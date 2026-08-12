<?php

namespace App\Domain\Finance\Models;

use App\Domain\Shared\Models\TenantModel;

final class FinanceRefund extends TenantModel
{
    protected function casts(): array
    {
        return ['decided_at' => 'immutable_datetime'];
    }
}
