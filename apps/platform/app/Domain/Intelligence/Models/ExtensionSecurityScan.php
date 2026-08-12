<?php

namespace App\Domain\Intelligence\Models;

use App\Domain\Shared\Models\TenantModel;

final class ExtensionSecurityScan extends TenantModel
{
    protected function casts(): array
    {
        return [
            'signature_valid' => 'boolean',
            'scanned_at' => 'immutable_datetime',
        ];
    }
}
