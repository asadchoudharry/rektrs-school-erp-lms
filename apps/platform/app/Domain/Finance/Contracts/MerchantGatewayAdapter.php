<?php

namespace App\Domain\Finance\Contracts;

use App\Domain\Finance\Models\PaymentGatewayProfile;

interface MerchantGatewayAdapter
{
    public function verifyConfiguration(PaymentGatewayProfile $profile): bool;

    /**
     * Authenticate and normalize the same payload in one operation.
     * Return null for unauthenticated or unsupported evidence.
     * Never post payments or write accounting records.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    public function verifyEvent(PaymentGatewayProfile $profile, array $payload, string $signature): ?array;
}
