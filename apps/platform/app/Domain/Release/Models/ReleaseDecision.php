<?php

namespace App\Domain\Release\Models;

use App\Domain\Shared\Models\TenantModel;

final class ReleaseDecision extends TenantModel
{
    protected function casts(): array
    {
        return ['decided_at' => 'immutable_datetime'];
    }
}
