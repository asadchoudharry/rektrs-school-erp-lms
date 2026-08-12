<?php

namespace App\Domain\Operations\Models;

use App\Domain\Shared\Models\TenantModel;

final class InventoryMovement extends TenantModel
{
    protected function casts(): array
    {
        return ['posted_at' => 'immutable_datetime'];
    }
}
