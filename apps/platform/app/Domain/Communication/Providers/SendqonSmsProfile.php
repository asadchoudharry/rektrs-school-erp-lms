<?php

namespace App\Domain\Communication\Providers;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Finance\Models\PaymentGatewayProfile;
use Illuminate\Support\Facades\DB;

final class SendqonSmsProfile
{
    public const CODE = 'sendqon';

    public const CAPABILITY = 'sms.send';

    public const ORIGIN = 'https://sendqon.rektrs.com';

    public function __construct(private readonly TenantContext $context) {}

    /**
     * Resolve governed metadata only, inside the delivery claim transaction.
     * A secret reference is not a credential or proof of authentication.
     *
     * @return array{profile_id: string, profile_version: int, secret_id: string, secret_version: int, configuration_checksum: string, credential_profile_id: string, credential_profile_version: int}|null
     */
    public function resolve(): ?array
    {
        $tenant = $this->context->tenantId();
        $now = now();
        $profile = DB::table('tenant_integration_profiles')
            ->where('tenant_id', $tenant)
            ->where('provider_code', self::CODE)
            ->where('category', 'communications')
            ->where('environment', 'sandbox')
            ->where('status', 'active')
            ->whereNotNull('approved_by_hash')
            ->where('active_from', '<=', $now)
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', $now))
            ->lockForUpdate()
            ->first();

        if ($profile === null
            || ! hash_equals(hash('sha256', self::ORIGIN), (string) $profile->endpoint_origin_hash)
            || ! in_array(self::CAPABILITY, (array) json_decode((string) $profile->capability_codes, true), true)) {
            return null;
        }

        $secret = DB::table('tenant_integration_secret_references')
            ->where('tenant_id', $tenant)
            ->where('profile_id', $profile->id)
            ->where('status', 'active')
            ->whereNull('revoked_at')
            ->where('activated_at', '<=', $now)
            ->where('expires_at', '>', $now)
            ->orderByDesc('version')
            ->lockForUpdate()
            ->first();

        if ($secret === null
            || ! preg_match('/^(vault|kms|secretsmanager|keyvault|doppler):\/\/[a-zA-Z0-9._\/-]{8,160}$/D', (string) $secret->secret_reference)
            || ! preg_match('/^[a-f0-9]{64}$/D', (string) $secret->secret_fingerprint_hash)) {
            return null;
        }

        // The latest governed authentication evidence must postdate rotation.
        $health = DB::table('tenant_integration_health_checks')
            ->where('tenant_id', $tenant)
            ->where('profile_id', $profile->id)
            ->where('probe_type', 'authentication')
            ->where('checked_at', '>=', $secret->activated_at)
            ->where('checked_at', '<=', $now)
            ->orderByDesc('checked_at')
            ->orderBy('result')
            ->orderByDesc('id')
            ->first();

        if ($health === null || $health->result !== 'healthy'
            || ! DB::table('tenant_integration_health_checks')->where('id', $health->id)->where('expires_at', '>', $now)->exists()) {
            return null;
        }

        $credentialsProfile = PaymentGatewayProfile::query()
            ->where('provider', self::CODE)
            ->where('institution_id', $this->context->institutionId())
            ->where(fn ($query) => $query->whereNull('campus_id')->orWhere('campus_id', $this->context->campusId()))
            ->where('mode', 'sandbox')
            ->where('status', 'active')
            ->whereNotNull('verified_at')
            ->lockForUpdate()->first();
        $credentials = $credentialsProfile?->decryptedCredentials();
        $token = $credentials['secret'] ?? null;
        if ($credentialsProfile === null || ! is_string($token) || trim($token) === '') {
            return null;
        }

        return [
            'profile_id' => (string) $profile->id,
            'profile_version' => (int) $profile->version,
            'secret_id' => (string) $secret->id,
            'secret_version' => (int) $secret->version,
            'credential_profile_id' => (string) $credentialsProfile->getKey(),
            'credential_profile_version' => (int) $credentialsProfile->configuration_version,
            'configuration_checksum' => (string) $profile->configuration_checksum,
        ];
    }
}
