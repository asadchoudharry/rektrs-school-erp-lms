<?php

namespace App\Domain\Learning\Models;

use App\Domain\Shared\Models\TenantModel;

final class LiveProviderProfile extends TenantModel
{
    protected function casts(): array
    {
        return [
            'capabilities' => 'array',
            'verified_at' => 'immutable_datetime',
        ];
    }
}
