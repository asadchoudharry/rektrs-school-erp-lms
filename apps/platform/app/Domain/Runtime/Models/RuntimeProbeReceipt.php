<?php

namespace App\Domain\Runtime\Models;

use App\Domain\Shared\Models\TenantModel;

final class RuntimeProbeReceipt extends TenantModel
{
    protected function casts(): array
    {
        return [
            'processed_at' => 'immutable_datetime',
        ];
    }
}
