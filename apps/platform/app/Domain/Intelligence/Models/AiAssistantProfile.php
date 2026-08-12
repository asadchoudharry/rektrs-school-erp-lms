<?php

namespace App\Domain\Intelligence\Models;

use App\Domain\Shared\Models\TenantModel;

final class AiAssistantProfile extends TenantModel
{
    protected function casts(): array
    {
        return [
            'human_review_required' => 'boolean',
            'provider_storage_enabled' => 'boolean',
            'approved_at' => 'immutable_datetime',
        ];
    }
}
