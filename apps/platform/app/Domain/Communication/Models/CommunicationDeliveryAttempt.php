<?php

namespace App\Domain\Communication\Models;

use App\Domain\Shared\Models\TenantModel;

final class CommunicationDeliveryAttempt extends TenantModel
{
    protected function casts(): array
    {
        return [
            'attempted_at' => 'immutable_datetime',
            'next_attempt_at' => 'immutable_datetime',
        ];
    }
}
