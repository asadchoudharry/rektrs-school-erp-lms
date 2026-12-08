<?php

namespace App\Domain\Finance\Support;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Finance\Contracts\PaymentGatewayVerifier;
use App\Domain\Finance\Models\PaymentGatewayProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ProfileBoundGatewayVerifier implements PaymentGatewayVerifier
{
    /** @var array<string, mixed>|null */
    private ?array $evidence = null;

    private ?string $digest = null;

    public function __construct(
        private readonly MerchantGatewayRegistry $registry,
        private readonly string $profileId,
        private readonly int $version,
    ) {}

    public function verify(string $provider, array $payload, string $signature): bool
    {
        $this->evidence = null;
        $this->digest = null;
        if (DB::transactionLevel() === 0) {
            return false;
        }
        $context = app(TenantContext::class);
        $profile = PaymentGatewayProfile::query()->whereKey($this->profileId)
            ->where('institution_id', $context->institutionId())->lockForUpdate()->first();
        if ($profile === null || $profile->provider !== $provider || $profile->mode !== 'sandbox'
            || $profile->status !== 'active' || $profile->verified_at === null
            || ! app(GatewayCredentialVault::class)->configured($profile)
            || (int) $profile->configuration_version !== $this->version
            || ($profile->campus_id !== null && $profile->campus_id !== $context->campusId())) {
            return false;
        }
        $result = $this->registry->adapter($provider)->verifyEvent($profile, $payload, $signature);
        if ($result === null || ($result['merchant_reference_hash'] ?? null) !== $profile->merchant_reference_hash
            || ($result['status'] ?? null) === 'paid') {
            // Paid events remain closed until trusted payment-intent correlation is implemented.
            return false;
        }
        $this->evidence = $result;
        $this->digest = hash('sha256', serialize([$context->tenantId(), $context->institutionId(), $provider, $payload]));

        return true;
    }

    public function normalize(string $provider, array $payload): array
    {
        $context = app(TenantContext::class);
        $digest = hash('sha256', serialize([$context->tenantId(), $context->institutionId(), $provider, $payload]));
        if ($this->evidence === null || $this->digest !== $digest || DB::transactionLevel() === 0) {
            throw ValidationException::withMessages(['payload' => 'Verified gateway evidence is required.']);
        }
        $result = $this->evidence;
        $this->evidence = null;
        $this->digest = null;

        return $result;
    }
}
