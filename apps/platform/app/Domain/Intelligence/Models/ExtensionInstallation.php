<?php

namespace App\Domain\Intelligence\Models;

use App\Domain\Shared\Models\TenantModel;

final class ExtensionInstallation extends TenantModel
{
    protected function casts(): array
    {
        return [
            'granted_permissions' => 'array',
            'decided_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }
}
