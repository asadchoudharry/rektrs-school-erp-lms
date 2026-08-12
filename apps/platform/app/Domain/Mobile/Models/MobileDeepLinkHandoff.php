<?php

namespace App\Domain\Mobile\Models;

use App\Domain\Shared\Models\TenantModel;

final class MobileDeepLinkHandoff extends TenantModel
{
    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'consumed_at' => 'immutable_datetime',
        ];
    }
}
