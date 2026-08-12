<?php

namespace App\Domain\Operations\Models;

use App\Domain\Shared\Models\TenantModel;

final class TransportMaintenanceOrder extends TenantModel
{
    protected function casts(): array
    {
        return ['due_on' => 'immutable_date', 'completed_at' => 'immutable_datetime'];
    }
}
