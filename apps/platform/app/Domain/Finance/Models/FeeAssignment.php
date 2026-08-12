<?php

namespace App\Domain\Finance\Models;

use App\Domain\Shared\Models\TenantModel;

final class FeeAssignment extends TenantModel
{
    protected function casts(): array
    {
        return [
            'assigned_on' => 'immutable_date',
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'next_due_on' => 'immutable_date',
            'evidence' => 'array',
        ];
    }
}
