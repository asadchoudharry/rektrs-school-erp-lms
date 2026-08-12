<?php

namespace App\Domain\Mobile\Models;

use App\Domain\Shared\Models\TenantModel;

final class MobileSyncCommand extends TenantModel
{
    protected function casts(): array
    {
        return [
            'occurred_at' => 'immutable_datetime',
            'applied_at' => 'immutable_datetime',
        ];
    }
}
