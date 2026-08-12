<?php

namespace App\Domain\Operations\Models;

use App\Domain\Shared\Models\TenantModel;

final class Employee extends TenantModel
{
    protected function casts(): array
    {
        return ['joined_on' => 'immutable_date', 'ended_on' => 'immutable_date', 'metadata' => 'array'];
    }
}
