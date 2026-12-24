<?php

namespace App\Domain\Identity\Models;

use App\Domain\Shared\Models\TenantModel;

final class MfaEnrollment extends TenantModel
{
    protected $hidden = ['secret_reference', 'challenge_checksum', 'recovery_code_hashes'];

    protected function casts(): array
    {
        return [
            'recovery_code_hashes' => 'array',
            'verified_at' => 'immutable_datetime',
            'last_used_login_step' => 'integer',
            'last_recovered_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }
}
