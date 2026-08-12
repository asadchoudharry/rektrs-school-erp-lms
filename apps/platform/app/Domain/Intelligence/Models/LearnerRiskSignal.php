<?php

namespace App\Domain\Intelligence\Models;

use App\Domain\Shared\Models\TenantModel;

final class LearnerRiskSignal extends TenantModel
{
    protected function casts(): array
    {
        return [
            'factor_evidence' => 'array',
            'reviewed_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
        ];
    }
}
