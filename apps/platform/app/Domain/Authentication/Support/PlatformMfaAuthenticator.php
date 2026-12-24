<?php

namespace App\Domain\Authentication\Support;

use App\Models\User;
use InvalidArgumentException;

final class PlatformMfaAuthenticator
{
    public function __construct(private readonly TotpVerifier $totp) {}

    /**
     * Verify a platform challenge and consume a recovery code atomically.
     * The caller must hold a write lock on the user row.
     */
    public function verify(User $user, string $challenge): ?string
    {
        $secret = $user->platform_mfa_secret;
        if (! is_string($secret) || $secret === '') {
            return null;
        }

        try {
            $matchedStep = $this->totp->matchedCounter($secret, $challenge);
            if (
                $matchedStep !== null
                && ($user->platform_mfa_last_used_step === null
                    || $matchedStep > $user->platform_mfa_last_used_step)
            ) {
                $user->forceFill(['platform_mfa_last_used_step' => $matchedStep])->save();

                return 'totp';
            }
        } catch (InvalidArgumentException) {
            return null;
        }

        $normalized = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $challenge) ?? '');
        if (strlen($normalized) !== 16) {
            return null;
        }

        $challengeHash = hash('sha256', $normalized);
        $recoveryHashes = $user->getAttribute('platform_mfa_recovery_codes');
        if (! is_array($recoveryHashes)) {
            $recoveryHashes = [];
        }
        foreach ($recoveryHashes as $index => $recoveryHash) {
            if (is_string($recoveryHash) && hash_equals($recoveryHash, $challengeHash)) {
                unset($recoveryHashes[$index]);
                $user->forceFill([
                    'platform_mfa_recovery_codes' => array_values($recoveryHashes),
                ])->save();

                return 'recovery_code';
            }
        }

        return null;
    }
}
