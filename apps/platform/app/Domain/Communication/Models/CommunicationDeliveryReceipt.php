<?php

namespace App\Domain\Communication\Models;

use App\Domain\Shared\Models\TenantModel;

final class CommunicationDeliveryReceipt extends TenantModel
{
    protected function casts(): array
    {
        return [
            'received_at' => 'immutable_datetime',
            'processed_at' => 'immutable_datetime',
        ];
    }
}
