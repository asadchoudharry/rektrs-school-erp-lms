<?php

namespace App\Domain\Operations\Models;

use App\Domain\Shared\Models\TenantModel;

final class HostelWelfareCase extends TenantModel
{
    protected function casts(): array
    {
        return ['retention_expires_at' => 'immutable_datetime', 'closed_at' => 'immutable_datetime'];
    }
}
