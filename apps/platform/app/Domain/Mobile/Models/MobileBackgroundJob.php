<?php

namespace App\Domain\Mobile\Models;

use App\Domain\Shared\Models\TenantModel;

final class MobileBackgroundJob extends TenantModel
{
    protected function casts(): array
    {
        return [
            'scheduled_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }
}
