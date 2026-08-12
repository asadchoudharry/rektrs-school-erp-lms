<?php

namespace App\Domain\Mobile\Models;

use App\Domain\Shared\Models\TenantModel;

final class MobileSyncCheckpoint extends TenantModel
{
    protected function casts(): array
    {
        return [
            'collections' => 'array',
            'pulled_at' => 'immutable_datetime',
            'acknowledged_at' => 'immutable_datetime',
        ];
    }
}
