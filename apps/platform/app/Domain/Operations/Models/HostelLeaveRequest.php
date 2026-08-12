<?php

namespace App\Domain\Operations\Models;

use App\Domain\Shared\Models\TenantModel;

final class HostelLeaveRequest extends TenantModel
{
    protected function casts(): array
    {
        return [
            'departs_at' => 'immutable_datetime',
            'returns_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
        ];
    }
}
