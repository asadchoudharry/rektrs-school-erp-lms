<?php

namespace App\Domain\Finance\Models;

use App\Domain\Shared\Models\TenantModel;

final class FinanceLedgerEntry extends TenantModel
{
    protected function casts(): array
    {
        return ['posted_at' => 'immutable_datetime'];
    }
}
