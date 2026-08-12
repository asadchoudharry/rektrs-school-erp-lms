<?php

namespace App\Domain\Operations\Models;

use App\Domain\Shared\Models\TenantModel;

final class TransportVehicle extends TenantModel
{
    protected function casts(): array
    {
        return ['inspection_due_on' => 'immutable_date'];
    }
}
