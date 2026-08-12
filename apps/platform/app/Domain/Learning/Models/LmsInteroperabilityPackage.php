<?php

namespace App\Domain\Learning\Models;

use App\Domain\Shared\Models\TenantModel;

final class LmsInteroperabilityPackage extends TenantModel
{
    protected function casts(): array
    {
        return [
            'launch_metadata' => 'array',
            'validation_evidence' => 'array',
            'approved_at' => 'immutable_datetime',
        ];
    }
}
