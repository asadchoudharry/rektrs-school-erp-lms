<?php

namespace App\Domain\Identity\Models;

use App\Domain\Shared\Models\TenantModel;

final class TenantDomain extends TenantModel
{
    protected $hidden = ['verification_token_hash'];

    protected function casts(): array
    {
        return [
            'verification_expires_at' => 'immutable_datetime',
            'verified_at' => 'immutable_datetime',
        ];
    }
}
