<?php

namespace App\Domain\Finance\Models;

use App\Domain\Shared\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class FinanceDocument extends TenantModel
{
    protected function casts(): array
    {
        return [
            'issued_on' => 'immutable_date',
            'due_on' => 'immutable_date',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(FinanceDocumentLine::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(FinancePaymentAllocation::class);
    }
}
