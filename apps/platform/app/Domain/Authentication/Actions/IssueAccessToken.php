<?php

namespace App\Domain\Authentication\Actions;

use App\Domain\Authentication\Support\AuthenticationAudit;
use App\Domain\Authentication\Support\PlatformMfaAuthenticator;
use App\Domain\Authentication\Support\TenantMfaAuthenticator;
use App\Domain\ControlPlane\Models\Tenant;
use App\Domain\Identity\Models\TenantMembership;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\NewAccessToken;

final class IssueAccessToken
{
    public function __construct(
        private readonly PostgresTenantScope $tenantScope,
        private readonly PlatformMfaAuthenticator $platformMfa,
        private readonly TenantMfaAuthenticator $tenantMfa,
        private readonly AuthenticationAudit $audit,
    ) {}

    /**
     * @param  array{email:string,password:string,device_name:string,tenant_id?:string|null,mfa_code?:string|null}  $input
     * @return array{access_token:NewAccessToken,abilities:list<string>,expires_at:CarbonImmutable,tenant_id:?string,mfa_method:?string}
     */
    public function handle(array $input, ?string $ipAddress, ?string $userAgent): array
    {
        $email = Str::lower(trim($input['email']));
        $tenantId = $input['tenant_id'] ?? null;

        /**
         * @var array{rejected:string,user:?User}|array{access_token:NewAccessToken,abilities:list<string>,expires_at:CarbonImmutable,tenant_id:?string,mfa_method:?string,user:User} $result
         */
        $result = DB::transaction(function () use ($input, $email, $tenantId): array {
            $user = User::query()->where('email', $email)->lockForUpdate()->first();
            $passwordValid = $user !== null
                ? Hash::check($input['password'], $user->password)
                : Hash::check($input['password'], (string) config('auth.dummy_password_hash'));

            if ($user === null || ! $passwordValid) {
                if ($user !== null) {
                    $this->recordFailedAttempt($user);
                }

                return ['rejected' => 'invalid_credentials', 'user' => $user];
            }

            if (($user->status ?? 'active') !== 'active') {
                return ['rejected' => 'account_unavailable', 'user' => $user];
            }

            /** @var mixed $lockedUntil */
            $lockedUntil = $user->locked_until;
            if ($this->isFuture($lockedUntil)) {
                return ['rejected' => 'account_locked', 'user' => $user];
            }

            if ($user->email_verified_at === null) {
                return ['rejected' => 'email_unverified', 'user' => $user];
            }

            $mfaMethod = null;
            if ($user->isPlatformIdentity()) {
                if ($tenantId !== null) {
                    return ['rejected' => 'platform_token_cannot_bind_tenant', 'user' => $user];
                }

                $mfaCode = $input['mfa_code'] ?? null;
                if (
                    $user->platform_mfa_verified_at === null
                    || ! is_string($mfaCode)
                    || ($mfaMethod = $this->platformMfa->verify($user, $mfaCode)) === null
                ) {
                    $this->recordFailedAttempt($user);

                    return ['rejected' => 'mfa_failed', 'user' => $user];
                }

                $abilities = ['platform:operator', "platform-role:{$user->platform_role}"];
                $expiresAt = CarbonImmutable::now()->addMinutes(
                    (int) config('sanctum.expiration', 60),
                );
            } else {
                if (! is_string($tenantId) || ! Str::isUuid($tenantId)) {
                    return ['rejected' => 'tenant_required', 'user' => $user];
                }

                $tenantActive = Tenant::query()->whereKey($tenantId)->where('status', 'active')->exists();
                if (! $tenantActive) {
                    return ['rejected' => 'tenant_unavailable', 'user' => $user];
                }

                // The locked user and membership serialize one-time login challenges.
                // Keep the enrollment row read/write inside the forced-RLS scope.
                $tenantMfaMethod = null;
                try {
                    $this->tenantScope->activate($tenantId);
                    $membership = TenantMembership::withoutGlobalScopes()
                        ->where('tenant_id', $tenantId)
                        ->where('user_id', $user->getKey())
                        ->whereIn('status', ['active', 'pending_mfa'])
                        ->lockForUpdate()
                        ->first();

                    if (
                        $membership !== null
                        && $membership->status === 'active'
                        && $this->tenantMfa->required($membership)
                        && $membership->mfa_verified_at !== null
                    ) {
                        $tenantMfaMethod = $this->tenantMfa->verify(
                            $tenantId,
                            (string) $user->getKey(),
                            $input['mfa_code'] ?? null,
                        );
                    }
                } finally {
                    $this->tenantScope->clear();
                }

                if ($membership === null) {
                    return ['rejected' => 'membership_unavailable', 'user' => $user];
                }

                if ($membership->status === 'pending_mfa') {
                    $abilities = ["tenant:{$tenantId}", 'identity:mfa:enroll'];
                    $expiresAt = CarbonImmutable::now()->addMinutes(10);
                } else {
                    if ($this->tenantMfa->required($membership)) {
                        if ($membership->mfa_verified_at === null) {
                            return ['rejected' => 'membership_mfa_incomplete', 'user' => $user];
                        }

                        if ($tenantMfaMethod === null) {
                            $this->recordFailedAttempt($user);

                            return ['rejected' => 'mfa_failed', 'user' => $user];
                        }

                        $mfaMethod = $tenantMfaMethod;
                    }

                    /** @var mixed $rawPermissions */
                    $rawPermissions = $membership->permissions;
                    $permissions = array_values(array_filter(
                        is_array($rawPermissions) ? $rawPermissions : [],
                        static fn (mixed $permission): bool => is_string($permission) && $permission !== '',
                    ));
                    $abilities = [
                        "tenant:{$tenantId}",
                        'tenant:access',
                        "role:{$membership->role_key}",
                        ...array_map(
                            static fn (string $permission): string => "permission:{$permission}",
                            $permissions,
                        ),
                    ];
                    $expiresAt = CarbonImmutable::now()->addMinutes(
                        (int) config('sanctum.expiration', 60),
                    );
                }
            }

            $abilities = array_values(array_unique($abilities));
            sort($abilities);
            $accessToken = $user->createToken(
                $input['device_name'],
                $abilities,
                $expiresAt,
            );

            if (Hash::needsRehash($user->password)) {
                $user->password = $input['password'];
            }
            $user->forceFill([
                'failed_authentication_count' => 0,
                'locked_until' => null,
                'last_authenticated_at' => now(),
            ])->save();

            return [
                'access_token' => $accessToken,
                'abilities' => $abilities,
                'expires_at' => $expiresAt,
                'tenant_id' => $tenantId,
                'mfa_method' => $mfaMethod,
                'user' => $user,
            ];
        }, attempts: 3);

        if (isset($result['rejected'])) {
            /** @var User|null $rejectedUser */
            $rejectedUser = $result['user'];
            $this->audit->record(
                eventType: 'access_token_issued',
                outcome: 'denied',
                email: $email,
                user: $rejectedUser,
                tenantId: is_string($tenantId) && Str::isUuid($tenantId) ? $tenantId : null,
                ipAddress: $ipAddress,
                userAgent: $userAgent,
                metadata: ['reason_code' => $result['rejected']],
            );

            throw ValidationException::withMessages([
                'email' => 'The provided credentials or access context are invalid.',
            ]);
        }

        /** @var NewAccessToken $accessToken */
        $accessToken = $result['access_token'];
        /** @var User $user */
        $user = $result['user'];
        $this->audit->record(
            eventType: 'access_token_issued',
            outcome: 'succeeded',
            email: $email,
            user: $user,
            tenantId: $result['tenant_id'],
            tokenId: $accessToken->accessToken->getKey(),
            ipAddress: $ipAddress,
            userAgent: $userAgent,
            metadata: [
                'ability_checksum' => hash('sha256', json_encode($result['abilities'], JSON_THROW_ON_ERROR)),
                'device_name_hash' => hash('sha256', $input['device_name']),
                'mfa_method' => $result['mfa_method'],
            ],
        );

        unset($result['user']);

        /** @var array{access_token:NewAccessToken,abilities:list<string>,expires_at:CarbonImmutable,tenant_id:?string,mfa_method:?string} $result */
        return $result;
    }

    private function recordFailedAttempt(User $user): void
    {
        $attempts = min(65_535, ((int) $user->failed_authentication_count) + 1);
        $user->forceFill([
            'failed_authentication_count' => $attempts,
            'locked_until' => $attempts >= 10 ? now()->addMinutes(15) : $user->locked_until,
        ])->save();
    }

    private function isFuture(mixed $value): bool
    {
        if ($value instanceof DateTimeInterface) {
            return $value->getTimestamp() > time();
        }

        if (! is_string($value) || $value === '') {
            return false;
        }

        $timestamp = strtotime($value);

        return $timestamp !== false && $timestamp > time();
    }
}
