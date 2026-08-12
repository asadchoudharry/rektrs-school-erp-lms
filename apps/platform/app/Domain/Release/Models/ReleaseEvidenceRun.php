<?php

namespace App\Domain\Release\Models;

use App\Domain\Shared\Models\TenantModel;

final class ReleaseEvidenceRun extends TenantModel
{
    protected function casts(): array
    {
        return ['executed_at' => 'immutable_datetime'];
    }
}
