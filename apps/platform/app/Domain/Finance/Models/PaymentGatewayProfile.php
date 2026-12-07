<?php

namespace App\Domain\Finance\Models;

use App\Domain\Shared\Models\TenantModel;

final class PaymentGatewayProfile extends TenantModel
{
    protected $hidden = ['secret_reference', 'merchant_reference_hash'];

    public function getEncryptedCredentialsAttribute(): ?array
    {
        if (! is_string($this->secret_reference) || $this->secret_reference === 'unprovisioned') {
            return null;
        }
        $credential = PaymentGatewayCredentialToken::query()->whereKey($this->secret_reference)
            ->where('payment_gateway_profile_id', $this->getKey())
            ->where('institution_id', $this->institution_id)->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))->first();
        return $credential?->encrypted_payload;
    }

    protected function casts(): array
    {
        return [
            'allowed_currencies' => 'array',
            'capabilities' => 'array',
            'verified_at' => 'immutable_datetime',
        ];
    }
}
