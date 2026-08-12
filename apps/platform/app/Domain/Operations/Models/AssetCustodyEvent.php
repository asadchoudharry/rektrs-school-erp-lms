<?php

namespace App\Domain\Operations\Models;

use App\Domain\Shared\Models\TenantModel;

final class AssetCustodyEvent extends TenantModel
{
    protected function casts(): array
    {
        return ['occurred_at' => 'immutable_datetime'];
    }
}
