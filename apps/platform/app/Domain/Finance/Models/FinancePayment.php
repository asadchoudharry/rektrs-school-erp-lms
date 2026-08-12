<?php

namespace App\Domain\Finance\Models;

use App\Domain\Shared\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class FinancePayment extends TenantModel
{
    protected function casts(): array
    {
        return ['received_at' => 'immutable_datetime'];
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(FinancePaymentAllocation::class);
    }
}
