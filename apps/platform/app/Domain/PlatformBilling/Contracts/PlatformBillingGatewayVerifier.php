<?php

namespace App\Domain\PlatformBilling\Contracts;

interface PlatformBillingGatewayVerifier
{
    public function verify(
        string $provider,
        string $signature,
        string $payloadChecksum,
        string $signatureEvidenceChecksum,
    ): bool;
}
