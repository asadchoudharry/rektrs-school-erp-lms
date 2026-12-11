<?php

declare(strict_types=1);

namespace App\Domain\Finance\Models;

use App\Domain\Shared\Models\TenantModel;

/**
 * @property array<string, mixed> $encrypted_payload
 * @property \Illuminate\Support\Carbon|null $expires_at
 * @property \Illuminate\Support\Carbon|null $revoked_at
 */
final class PaymentGatewayCredentialToken extends TenantModel
{
    protected $hidden = ['id', 'encrypted_payload'];

    protected function casts(): array
    {
        return ['encrypted_payload' => 'encrypted:array', 'expires_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime'];
    }
}
