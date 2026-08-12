<?php

namespace App\Domain\Operations\Models;

use App\Domain\Shared\Models\TenantModel;

final class PayrollEntry extends TenantModel
{
    protected function casts(): array
    {
        return ['earning_lines' => 'array', 'deduction_lines' => 'array'];
    }
}
