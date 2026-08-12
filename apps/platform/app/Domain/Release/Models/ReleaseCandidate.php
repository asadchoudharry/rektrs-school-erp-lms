<?php

namespace App\Domain\Release\Models;

use App\Domain\Shared\Models\TenantModel;

final class ReleaseCandidate extends TenantModel
{
    protected function casts(): array
    {
        return [
            'evidence_expires_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime',
        ];
    }
}
