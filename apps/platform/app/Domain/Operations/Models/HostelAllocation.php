<?php

namespace App\Domain\Operations\Models;

use App\Domain\Shared\Models\TenantModel;

final class HostelAllocation extends TenantModel
{
    protected function casts(): array
    {
        return ['check_in_at' => 'immutable_datetime', 'check_out_at' => 'immutable_datetime'];
    }
}
