<?php

namespace App\Domain\Release\Models;

use App\Domain\Shared\Models\TenantModel;

final class ReleaseCutoverPlan extends TenantModel
{
    protected function casts(): array
    {
        return ['scheduled_at' => 'immutable_datetime'];
    }
}
