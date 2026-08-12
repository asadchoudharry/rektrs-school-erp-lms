<?php

namespace App\Domain\Release\Models;

use App\Domain\Shared\Models\TenantModel;

final class ReleaseMigrationRehearsal extends TenantModel
{
    protected function casts(): array
    {
        return ['rehearsed_at' => 'immutable_datetime'];
    }
}
