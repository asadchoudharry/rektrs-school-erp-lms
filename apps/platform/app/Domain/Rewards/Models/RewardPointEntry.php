<?php

namespace App\Domain\Rewards\Models;

use App\Domain\Shared\Models\TenantModel;

final class RewardPointEntry extends TenantModel
{
    public const UPDATED_AT = null;

    protected $hidden = ['request_key_hash', 'request_fingerprint'];

    protected function casts(): array
    {
        return ['points_delta' => 'integer', 'created_at' => 'immutable_datetime'];
    }
}
