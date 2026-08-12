<?php

namespace App\Domain\Learning\Models;

use App\Domain\Shared\Models\TenantModel;

final class LmsXapiStatement extends TenantModel
{
    protected function casts(): array
    {
        return [
            'completion' => 'boolean',
            'success' => 'boolean',
            'extensions' => 'array',
            'occurred_at' => 'immutable_datetime',
            'received_at' => 'immutable_datetime',
        ];
    }
}
