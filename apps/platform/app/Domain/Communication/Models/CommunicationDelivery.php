<?php

namespace App\Domain\Communication\Models;

use App\Domain\Shared\Models\TenantModel;

final class CommunicationDelivery extends TenantModel
{
    protected function casts(): array
    {
        return [
            'scheduled_for' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
            'read_at' => 'immutable_datetime',
        ];
    }
}
