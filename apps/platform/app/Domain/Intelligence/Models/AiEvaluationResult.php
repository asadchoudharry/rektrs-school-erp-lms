<?php

namespace App\Domain\Intelligence\Models;

use App\Domain\Shared\Models\TenantModel;

final class AiEvaluationResult extends TenantModel
{
    protected function casts(): array
    {
        return [
            'evaluated_at' => 'immutable_datetime',
        ];
    }
}
