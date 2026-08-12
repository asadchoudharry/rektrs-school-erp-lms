<?php

namespace App\Domain\Operations\Models;

use App\Domain\Shared\Models\TenantModel;

final class HostelMealEvent extends TenantModel
{
    protected function casts(): array
    {
        return ['served_at' => 'immutable_datetime'];
    }
}
