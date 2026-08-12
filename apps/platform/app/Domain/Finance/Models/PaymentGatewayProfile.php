<?php

namespace App\Domain\Finance\Models;

use App\Domain\Shared\Models\TenantModel;

final class PaymentGatewayProfile extends TenantModel
{
    protected function casts(): array
    {
        return [
            'allowed_currencies' => 'array',
            'capabilities' => 'array',
            'verified_at' => 'immutable_datetime',
        ];
    }
}
