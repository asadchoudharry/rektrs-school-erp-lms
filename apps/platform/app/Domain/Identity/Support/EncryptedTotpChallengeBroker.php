<?php

namespace App\Domain\Identity\Support;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Authentication\Support\TotpVerifier;
use App\Domain\Identity\Contracts\MfaChallengeBroker;
use App\Domain\Identity\Models\MfaEnrollment;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class EncryptedTotpChallengeBroker implements MfaChallengeBroker
{
    public function __construct(
        private readonly TotpVerifier $totp,
        private readonly TenantContext $context,
    ) {}

    /** @return array{secret_reference:string,challenge_checksum:string,activation_payload:string} */
    public function begin(User $user, string $method): array
    {
        if ($method !== 'totp') {
            throw ValidationException::withMessages([
                'method' => 'This MFA provider does not support that method. Use TOTP.',
            ]);
        }

        $tenantId = $this->context->tenantId();
        $secret = $this->totp->generateSecret();

        return [
            'secret_reference' => 'encrypted:v1:'.Crypt::encryptString($secret),
            'challenge_checksum' => $this->checksum($tenantId, (string) $user->getKey(), $method, $secret),
            'activation_payload' => $this->totp->provisioningUri($secret, (string) $user->email, 'REKTRS'),
        ];
    }

    public function verify(MfaEnrollment $enrollment, string $challengeResponse): bool
    {
        if ($enrollment->method !== 'totp' || $enrollment->status !== 'pending') {
            return false;
        }

        $reference = $enrollment->getAttribute('secret_reference');
        if (! is_string($reference) || ! str_starts_with($reference, 'encrypted:v1:')) {
            return false;
        }

        try {
            $secret = Crypt::decryptString(substr($reference, strlen('encrypted:v1:')));
            if (! hash_equals(
                (string) $enrollment->challenge_checksum,
                $this->checksum((string) $enrollment->tenant_id, (string) $enrollment->user_id, 'totp', $secret),
            )) {
                return false;
            }

            return $this->totp->verify($secret, $challengeResponse);
        } catch (DecryptException|InvalidArgumentException) {
            return false;
        }
    }

    private function checksum(string $tenantId, string $userId, string $method, string $secret): string
    {
        return hash('sha256', json_encode([
            'tenant' => $tenantId,
            'user' => $userId,
            'method' => $method,
            'secret' => $secret,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }
}
