<?php

namespace App\Domain\Operations\Models;

use App\Domain\Shared\Models\TenantModel;

final class PayrollRun extends TenantModel
{
    protected function casts(): array
    {
        return ['approved_at' => 'immutable_datetime'];
    }
}
