<?php

namespace App\Domain\Finance\Models;

use App\Domain\Shared\Models\TenantModel;

final class FeePlanLine extends TenantModel
{
    protected function casts(): array
    {
        return [
            'due_on' => 'immutable_date',
            'tax_profile' => 'array',
            'refundable' => 'boolean',
            'optional' => 'boolean',
        ];
    }
}
