<?php

namespace App\Domain\Intelligence\Models;

use App\Domain\Shared\Models\TenantModel;

final class AiInteractionRun extends TenantModel
{
    protected function casts(): array
    {
        return [
            'evidence_references' => 'array',
            'human_review_required' => 'boolean',
            'expires_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }
}
