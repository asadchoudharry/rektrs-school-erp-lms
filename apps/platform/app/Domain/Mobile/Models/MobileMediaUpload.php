<?php

namespace App\Domain\Mobile\Models;

use App\Domain\Shared\Models\TenantModel;

final class MobileMediaUpload extends TenantModel
{
    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'released_at' => 'immutable_datetime',
        ];
    }
}
