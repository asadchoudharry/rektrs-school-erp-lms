<?php

namespace App\Domain\Intelligence\Models;

use App\Domain\Shared\Models\TenantModel;

final class AiGuardianConsent extends TenantModel
{
    protected function casts(): array
    {
        return [
            'granted_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
        ];
    }
}
