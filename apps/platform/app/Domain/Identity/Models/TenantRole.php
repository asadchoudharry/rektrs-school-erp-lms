<?php

namespace App\Domain\Identity\Models;

use App\Domain\Shared\Models\TenantModel;

final class TenantRole extends TenantModel
{
    protected function casts(): array
    {
        return [
            'permissions' => 'array',
            'is_privileged' => 'boolean',
            'is_system' => 'boolean',
        ];
    }
}
