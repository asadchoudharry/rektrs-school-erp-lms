<?php

declare(strict_types=1);

namespace App\Domain\Finance\Support;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Finance\Models\PaymentGatewayCredentialToken;
use App\Domain\Finance\Models\PaymentGatewayProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

final class GatewayCredentialVault
{
    /** @return Builder<PaymentGatewayCredentialToken>|null */
    private function tokenQuery(PaymentGatewayProfile $profile): ?Builder
    {
        $context = app(TenantContext::class);
        $reference = $profile->getAttribute('secret_reference');
        if (! is_string($reference) || ! Str::isUuid($reference)
            || $profile->tenant_id !== $context->tenantId()
            || $profile->institution_id !== $context->institutionId()
            || ($profile->campus_id !== null && $profile->campus_id !== $context->campusId())) {
            return null;
        }

        return PaymentGatewayCredentialToken::query()->whereKey($reference)
            ->where('tenant_id', $context->tenantId())
            ->where('institution_id', $context->institutionId())
            ->where('payment_gateway_profile_id', $profile->getKey())
            ->where('status', 'consumed');
    }

    public function configured(PaymentGatewayProfile $profile): bool
    {
        return $this->tokenQuery($profile)?->exists() ?? false;
    }

    /** @return array<string, mixed>|null */
    public function resolve(PaymentGatewayProfile $profile): ?array
    {
        $token = $this->tokenQuery($profile)?->first();
        $payload = $token?->getAttribute('encrypted_payload');

        return is_array($payload) ? $payload : null;
    }
}
