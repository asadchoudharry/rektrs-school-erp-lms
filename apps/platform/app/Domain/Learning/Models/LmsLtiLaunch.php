<?php

namespace App\Domain\Learning\Models;

use App\Domain\Shared\Models\TenantModel;

final class LmsLtiLaunch extends TenantModel
{
    protected function casts(): array
    {
        return [
            'launched_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
        ];
    }
}
