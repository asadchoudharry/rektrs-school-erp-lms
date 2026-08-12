<?php

namespace App\Domain\Intelligence\Models;

use App\Domain\Shared\Models\TenantModel;

final class ExtensionPackage extends TenantModel
{
    protected function casts(): array
    {
        return [
            'requested_permissions' => 'array',
            'data_scopes' => 'array',
            'verified_at' => 'immutable_datetime',
        ];
    }
}
