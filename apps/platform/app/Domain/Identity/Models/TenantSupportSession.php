<?php

namespace App\Domain\Identity\Models;

use App\Domain\Shared\Models\TenantModel;

final class TenantSupportSession extends TenantModel
{
    protected $hidden = ['session_token_hash'];

    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'approval_expires_at' => 'immutable_datetime',
            'starts_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }
}
