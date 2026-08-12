<?php

namespace App\Domain\Intelligence\Models;

use App\Domain\Shared\Models\TenantModel;

final class AiRetrievalReceipt extends TenantModel
{
    protected function casts(): array
    {
        return [
            'evidence_references' => 'array',
            'approved_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
        ];
    }
}
