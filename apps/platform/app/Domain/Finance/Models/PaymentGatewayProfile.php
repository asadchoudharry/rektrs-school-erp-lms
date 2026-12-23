<?php

namespace App\Domain\Finance\Models;

use App\Domain\Finance\Support\GatewayCredentialVault;
use App\Domain\Shared\Models\TenantModel;
use Illuminate\Support\Str;

final class PaymentGatewayProfile extends TenantModel
{
    protected $hidden = ['secret_reference', 'merchant_reference_hash', 'encrypted_credentials'];

    /** @return array<string, mixed>|null */
    public function decryptedCredentials(): ?array
    {
        $reference = $this->getAttribute('secret_reference');
        if ($this->provider === 'sendqon' && is_string($reference) && Str::isUuid($reference)) {
            return app(GatewayCredentialVault::class)->resolve($this);
        }

        $credentials = $this->getAttribute('encrypted_credentials');

        return is_array($credentials) ? $credentials : null;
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
