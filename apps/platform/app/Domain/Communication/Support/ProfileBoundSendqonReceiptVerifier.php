<?php

namespace App\Domain\Communication\Support;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Communication\Contracts\SendqonReceiptVerifier;
use App\Domain\Communication\Providers\SendqonSmsProfile;
use App\Domain\Finance\Models\PaymentGatewayProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ProfileBoundSendqonReceiptVerifier implements SendqonReceiptVerifier
{
    /** @var array<string, mixed>|null */
    private ?array $evidence = null;

    private ?string $digest = null;

    public function __construct(
        private readonly string $profileId,
        private readonly int $version,
    ) {}

    /** @param array<string, mixed> $payload */
    public function verify(string $provider, array $payload, string $signature): bool
    {
        $this->evidence = null;
        $this->digest = null;
        if (DB::transactionLevel() === 0 || $provider !== SendqonSmsProfile::CODE) {
            return false;
        }
        $context = app(TenantContext::class);
        $profile = PaymentGatewayProfile::query()->whereKey($this->profileId)
            ->where('institution_id', $context->institutionId())
            ->where(fn ($query) => $query->whereNull('campus_id')->orWhere('campus_id', $context->campusId()))
            ->lockForUpdate()->first();
        if ($profile === null || $profile->provider !== SendqonSmsProfile::CODE
            || $profile->mode !== 'sandbox' || $profile->status !== 'active'
            || $profile->verified_at === null
            || $profile->getAttribute('encrypted_credentials') === null
            || (int) $profile->configuration_version !== $this->version
            || ($profile->campus_id !== null && $profile->campus_id !== $context->campusId())) {
            return false;
        }
        $credentials = $profile->decryptedCredentials();
        $secret = $credentials['secret'] ?? null;
        if (! is_string($secret) || trim($secret) === '') {
            return false;
        }
        if (! hash_equals(hash_hmac('sha256', json_encode($payload, JSON_THROW_ON_ERROR), $secret), $signature)) {
            return false;
        }
        $this->evidence = [
            'event_id' => (string) ($payload['id'] ?? ''),
            'event_type' => 'sendqon.delivery_receipt',
            'status' => (string) ($payload['status'] ?? ''),
            'message_id' => (string) ($payload['message_id'] ?? ''),
            'failure_code' => $payload['failure_code'] ?? null,
            'occurred_at' => $payload['occurred_at'] ?? null,
        ];
        $this->digest = hash('sha256', serialize([$context->tenantId(), $context->institutionId(), $provider, $payload]));

        return true;
    }

    /** @param array<string, mixed> $payload */
    public function normalize(string $provider, array $payload): array
    {
        $context = app(TenantContext::class);
        $digest = hash('sha256', serialize([$context->tenantId(), $context->institutionId(), $provider, $payload]));
        if ($this->evidence === null || $this->digest !== $digest || DB::transactionLevel() === 0) {
            throw ValidationException::withMessages(['payload' => 'Verified Sendqon receipt evidence is required.']);
        }
        $result = $this->evidence;
        $this->evidence = null;
        $this->digest = null;

        return $result;
    }
}
