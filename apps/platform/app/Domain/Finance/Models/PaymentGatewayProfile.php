<?php

namespace App\Domain\Finance\Models;

use App\Domain\Shared\Models\TenantModel;

final class PaymentGatewayProfile extends TenantModel
{
    protected $hidden = ['secret_reference', 'merchant_reference_hash', 'encrypted_credentials'];

    /** @return array<string, mixed>|null */
    public function decryptedCredentials(): ?array
    {
        $value = $this->getAttribute('encrypted_credentials');

        return is_array($value) ? $value : null;
    }

    protected function casts(): array
    {
        return [
            'encrypted_credentials' => 'encrypted:array',
            'allowed_currencies' => 'array',
            'capabilities' => 'array',
            'verified_at' => 'immutable_datetime',
        ];
    }
}
