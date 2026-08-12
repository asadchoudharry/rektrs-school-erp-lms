<?php

namespace App\Domain\Mobile\Models;

use App\Domain\Shared\Models\TenantModel;

final class MobileReleaseArtifact extends TenantModel
{
    protected function casts(): array
    {
        return [
            'approved_at' => 'immutable_datetime',
        ];
    }
}
