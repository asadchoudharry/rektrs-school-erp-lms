<?php

namespace App\Domain\Finance\Models;

use App\Domain\Shared\Models\TenantModel;

final class PaymentGatewayEvent extends TenantModel
{
    protected function casts(): array
    {
        return [
            'normalized_payload' => 'array',
            'received_at' => 'immutable_datetime',
            'processed_at' => 'immutable_datetime',
        ];
    }
}
