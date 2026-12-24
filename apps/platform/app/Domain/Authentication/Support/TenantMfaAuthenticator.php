<?php

namespace App\Domain\Authentication\Support;

use App\Domain\Identity\Models\MfaEnrollment;
use App\Domain\Identity\Models\TenantMembership;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use InvalidArgumentException;

final class TenantMfaAuthenticator
{
    public function __construct(private readonly TotpVerifier $totp) {}

    public function required(TenantMembership $membership): bool
    {
        return $membership->mfa_required_at !== null
            || in_array($membership->role_key, ['tenant_owner', 'institution_admin', 'school_admin'], true);
    }

    /**
     * The access-token and password-discovery endpoints do not initialize
     * TenantContext. All queries use explicit tenant/user predicates under
     * already-activated PostgreSQL forced RLS instead of the Eloquent scope.
     */
    public function hasVerifiedEnrollment(string $tenantId, string $userId): bool
    {
        return MfaEnrollment::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->where('method', 'totp')
            ->where('status', 'verified')
            ->whereNotNull('verified_at')
            ->whereNull('revoked_at')
            ->exists();
    }

    /** Caller must lock the user row and retain one transaction while verifying. */
    public function verify(string $tenantId, string $userId, ?string $code): ?string
    {
        if (! is_string($code) || ! preg_match('/^\d{6}$/', $code)) {
            return null;
        }

        $enrollment = MfaEnrollment::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->where('method', 'totp')
            ->where('status', 'verified')
            ->whereNotNull('verified_at')
            ->whereNull('revoked_at')
            ->lockForUpdate()
            ->first();
        if ($enrollment === null) {
            return null;
        }

        $reference = $enrollment->getAttribute('secret_reference');
        if (! is_string($reference) || ! str_starts_with($reference, 'encrypted:v1:')) {
            return null;
        }

        try {
            $secret = Crypt::decryptString(substr($reference, strlen('encrypted:v1:')));
            $checksum = hash('sha256', json_encode([
                'tenant' => $tenantId, 'user' => $userId, 'method' => 'totp', 'secret' => $secret,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
            if (! hash_equals((string) $enrollment->challenge_checksum, $checksum)) {
                return null;
            }

            $step = $this->totp->matchedCounter($secret, $code);
            if ($step === null || ($enrollment->last_used_login_step !== null
                && $step <= (int) $enrollment->last_used_login_step)) {
                return null;
            }
            $enrollment->forceFill(['last_used_login_step' => $step])->save();

            return 'totp';
        } catch (DecryptException|InvalidArgumentException) {
            return null;
        }
    }
}
