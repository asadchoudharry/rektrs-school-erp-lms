<?php

namespace App\Domain\Release\Models;

use App\Domain\Shared\Models\TenantModel;

final class ReleaseRestoreDrill extends TenantModel
{
    protected function casts(): array
    {
        return [
            'control_totals_match' => 'boolean',
            'restored_at' => 'immutable_datetime',
        ];
    }
}
