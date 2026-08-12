<?php

namespace App\Domain\Authentication\Actions;

use App\Domain\Authentication\Support\AuthenticationAudit;
use App\Domain\Authentication\Support\CredentialPolicy;
use App\Domain\Authentication\Support\TotpVerifier;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class BootstrapPlatformOwner
{
    public function __construct(
        private readonly CredentialPolicy $credentialPolicy,
        private readonly TotpVerifier $totp,
        private readonly AuthenticationAudit $audit,
    ) {}

    /**
     * @return array{user:User,recovery_codes:list<string>,provisioning_uri:string}
     */
    public function handle(
        string $name,
        string $email,
        string $password,
        string $totpSecret,
        string $totpCode,
    ): array {
        $name = trim($name);
        $email = Str::lower(trim($email));

        if ($name === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages([
                'identity' => 'A valid operator name and email address are required.',
            ]);
        }

        $this->credentialPolicy->validate($password, $name, $email);
        try {
            $matchedTotpStep = $this->totp->matchedCounter($totpSecret, $totpCode);
        } catch (InvalidArgumentException) {
            $matchedTotpStep = null;
        }
        if ($matchedTotpStep === null) {
            throw ValidationException::withMessages([
                'totp_code' => 'The authenticator code did not verify the supplied TOTP secret.',
            ]);
        }

        $recoveryCodes = array_map(
            static function (): string {
                $code = strtoupper(bin2hex(random_bytes(8)));

                return implode('-', str_split($code, 4));
            },
            range(1, 10),
        );
        $recoveryHashes = array_map(
            static fn (string $code): string => hash('sha256', str_replace('-', '', $code)),
            $recoveryCodes,
        );

        $user = DB::transaction(function () use (
            $name,
            $email,
            $password,
            $totpSecret,
            $matchedTotpStep,
            $recoveryHashes,
        ): User {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement("select pg_advisory_xact_lock(hashtextextended('platform-owner-bootstrap', 0))");
            }

            if (User::query()->where('platform_role', 'platform_super_admin')->exists()) {
                throw ValidationException::withMessages([
                    'platform_owner' => 'The first platform owner has already been bootstrapped.',
                ]);
            }
            if (User::query()->where('email', $email)->exists()) {
                throw ValidationException::withMessages([
                    'email' => 'The platform owner email is already registered.',
                ]);
            }

            $user = User::query()->create([
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'platform_role' => 'platform_super_admin',
                'status' => 'active',
                'email_verified_at' => now(),
                'credentials_changed_at' => now(),
                'platform_mfa_secret' => $totpSecret,
                'platform_mfa_recovery_codes' => $recoveryHashes,
                'platform_mfa_verified_at' => now(),
                'platform_mfa_last_used_step' => $matchedTotpStep,
            ]);

            $this->audit->record(
                eventType: 'platform_owner_bootstrapped',
                outcome: 'succeeded',
                email: $user->email,
                user: $user,
                metadata: [
                    'mfa_method' => 'totp',
                    'recovery_code_count' => count($recoveryHashes),
                ],
            );

            return $user;
        }, attempts: 3);

        return [
            'user' => $user,
            'recovery_codes' => $recoveryCodes,
            'provisioning_uri' => $this->totp->provisioningUri(
                $totpSecret,
                $email,
                (string) config('app.name'),
            ),
        ];
    }
}
