<?php

namespace App\Domain\Finance\Models;

use App\Domain\Shared\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class FeePlan extends TenantModel
{
    protected function casts(): array
    {
        return ['published_at' => 'immutable_datetime'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(FeePlanLine::class);
    }
}
