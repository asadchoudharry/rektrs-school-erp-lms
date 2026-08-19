<?php

namespace App\Domain\Authentication\Actions;

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Authentication\Support\AuthenticationAudit;
use App\Domain\ControlPlane\Models\Campus;
use App\Domain\ControlPlane\Models\Institution;
use App\Domain\ControlPlane\Models\Tenant;
use App\Domain\Identity\Models\TenantMembership;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class DiscoverSchoolContexts
{
    public function __construct(
        private readonly PostgresTenantScope $tenantScope,
        private readonly AuthenticationAudit $audit,
    ) {}

    /**
     * @param  array{email:string,password:string}  $input
     * @return array<int, array<string, mixed>>
     */
    public function handle(array $input, ?string $ipAddress, ?string $userAgent): array
    {
        $email = Str::lower(trim($input['email']));

        /** @var array{rejected:string,user:?User}|array{contexts:array<int, array<string, mixed>>,user:User} $result */
        $result = DB::transaction(function () use ($email, $input): array {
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

            if ($user->isPlatformIdentity()) {
                return ['rejected' => 'platform_identity_requires_platform_login', 'user' => $user];
            }

            if (DB::getDriverName() !== 'pgsql') {
                return ['rejected' => 'postgresql_required', 'user' => $user];
            }

            DB::statement(
                "select set_config('app.authenticated_user_id', ?, true)",
                [(string) $user->getKey()],
            );

            /** @var Collection<int, TenantMembership> $memberships */
            $memberships = TenantMembership::withoutGlobalScopes()
                ->where('user_id', $user->getKey())
                ->whereIn('status', ['active', 'pending_mfa'])
                ->orderBy('tenant_id')
                ->get([
                    'id',
                    'tenant_id',
                    'role_key',
                    'status',
                    'mfa_required_at',
                    'mfa_verified_at',
                ]);

            if ($memberships->isEmpty()) {
                return ['rejected' => 'membership_unavailable', 'user' => $user];
            }

            $tenantIds = $memberships->pluck('tenant_id')->filter()->values()->all();
            $tenants = Tenant::query()
                ->whereIn('id', $tenantIds)
                ->where('status', 'active')
                ->get(['id', 'slug', 'legal_name', 'timezone', 'locale'])
                ->keyBy(fn (Tenant $tenant): string => (string) $tenant->getKey());

            $contexts = [];
            foreach ($memberships as $membership) {
                $tenantId = (string) $membership->tenant_id;
                /** @var Tenant|null $tenant */
                $tenant = $tenants->get($tenantId);
                if ($tenant === null) {
                    continue;
                }

                $this->tenantScope->activate($tenantId);
                try {
                    $institutions = Institution::query()
                        ->where('tenant_id', $tenantId)
                        ->where('status', 'active')
                        ->orderBy('name')
                        ->get(['id', 'tenant_id', 'name', 'timezone', 'locale']);
                    $institutionIds = $institutions->pluck('id')->all();

                    $campuses = Campus::query()
                        ->where('tenant_id', $tenantId)
                        ->whereIn('institution_id', $institutionIds)
                        ->where('status', 'active')
                        ->orderBy('name')
                        ->get(['id', 'tenant_id', 'institution_id', 'name', 'code', 'timezone']);
                    $campusIds = $campuses->pluck('id')->all();

                    $sessions = AcademicSession::withoutGlobalScopes()
                        ->where('tenant_id', $tenantId)
                        ->whereIn('institution_id', $institutionIds)
                        ->whereIn('campus_id', $campusIds)
                        ->where('status', 'active')
                        ->orderByDesc('is_current')
                        ->orderByDesc('starts_on')
                        ->get([
                            'id',
                            'tenant_id',
                            'institution_id',
                            'campus_id',
                            'code',
                            'name',
                            'starts_on',
                            'ends_on',
                            'status',
                            'is_current',
                        ]);
                } finally {
                    $this->tenantScope->clear();
                }

                $contexts[] = [
                    'tenant' => [
                        'id' => $tenantId,
                        'name' => (string) $tenant->legal_name,
                        'slug' => (string) $tenant->slug,
                        'timezone' => (string) $tenant->timezone,
                        'locale' => (string) $tenant->locale,
                    ],
                    'membership' => [
                        'id' => (string) $membership->getKey(),
                        'role_key' => (string) $membership->role_key,
                        'status' => (string) $membership->status,
                        'access_state' => $this->membershipAccessState($membership),
                    ],
                    'institutions' => $institutions->map(function (Institution $institution) use ($campuses, $sessions): array {
                        $institutionId = (string) $institution->getKey();

                        return [
                            'id' => $institutionId,
                            'name' => (string) $institution->name,
                            'timezone' => (string) $institution->timezone,
                            'locale' => (string) $institution->locale,
                            'campuses' => $campuses
                                ->where('institution_id', $institutionId)
                                ->values()
                                ->map(function (Campus $campus) use ($sessions): array {
                                    $campusId = (string) $campus->getKey();

                                    return [
                                        'id' => $campusId,
                                        'name' => (string) $campus->name,
                                        'code' => (string) $campus->code,
                                        'timezone' => (string) $campus->timezone,
                                        'academic_sessions' => $sessions
                                            ->where('campus_id', $campusId)
                                            ->values()
                                            ->map(static fn (AcademicSession $session): array => [
                                                'id' => (string) $session->getKey(),
                                                'code' => (string) $session->code,
                                                'name' => (string) $session->name,
                                                'starts_on' => $session->starts_on?->toDateString(),
                                                'ends_on' => $session->ends_on?->toDateString(),
                                                'is_current' => (bool) $session->is_current,
                                            ])
                                            ->all(),
                                    ];
                                })
                                ->all(),
                        ];
                    })->all(),
                ];
            }

            if ($contexts === []) {
                return ['rejected' => 'tenant_unavailable', 'user' => $user];
            }

            $user->forceFill([
                'failed_authentication_count' => 0,
                'locked_until' => null,
                'last_authenticated_at' => now(),
            ])->save();

            return ['contexts' => $contexts, 'user' => $user];
        }, attempts: 3);

        if (isset($result['rejected'])) {
            /** @var User|null $rejectedUser */
            $rejectedUser = $result['user'];
            $this->audit->record(
                eventType: 'school_context_discovered',
                outcome: 'denied',
                email: $email,
                user: $rejectedUser,
                ipAddress: $ipAddress,
                userAgent: $userAgent,
                metadata: ['reason_code' => $result['rejected']],
            );

            throw ValidationException::withMessages([
                'email' => 'The provided credentials or school access context are invalid.',
            ]);
        }

        /** @var User $user */
        $user = $result['user'];
        $this->audit->record(
            eventType: 'school_context_discovered',
            outcome: 'succeeded',
            email: $email,
            user: $user,
            ipAddress: $ipAddress,
            userAgent: $userAgent,
            metadata: ['context_count' => count($result['contexts'])],
        );

        return $result['contexts'];
    }

    private function membershipAccessState(TenantMembership $membership): string
    {
        if ($membership->status === 'pending_mfa') {
            return 'mfa_enrollment_required';
        }

        if ($membership->mfa_required_at !== null && $membership->mfa_verified_at === null) {
            return 'mfa_verification_required';
        }

        return 'ready';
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
