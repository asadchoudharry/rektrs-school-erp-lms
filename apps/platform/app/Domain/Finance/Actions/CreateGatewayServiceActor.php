<?php

declare(strict_types=1);

namespace App\Domain\Finance\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Finance\Models\PaymentGatewayProfile;
use App\Domain\Identity\Models\TenantMembership;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CreateGatewayServiceActor
{
    /** @return array{actor:User,token:string,expires_at:string,abilities:list<string>} */
    public function handle(User $administrator, string $profileId, int $version): array
    {
        Gate::forUser($administrator)->authorize('finance.gateways.manage');
        $context = app(TenantContext::class);
        $tenantId = $context->tenantId();
        $institutionId = $context->institutionId() ?? throw ValidationException::withMessages(['context' => 'Institution context required.']);

        return DB::transaction(function () use ($administrator, $profileId, $version, $context, $tenantId, $institutionId): array {
            $profile = PaymentGatewayProfile::query()->whereKey($profileId)->where('institution_id', $institutionId)
                ->where(function ($query) use ($context): void {
                    $query->whereNull('campus_id')->orWhere('campus_id', $context->campusId());
                })->lockForUpdate()->firstOrFail();
            abort_if((int) $profile->configuration_version !== $version, 409, 'Gateway profile configuration changed.');
            if ($profile->mode !== 'sandbox' || $profile->status !== 'disabled') {
                throw ValidationException::withMessages(['profile' => 'Disable the sandbox profile before provisioning a service actor.']);
            }

            $email = 'gateway+'.str_replace('-', '', $profile->getKey()).'@service.rektrs.invalid';
            $actor = User::query()->where('email', $email)->lockForUpdate()->first();
            if ($actor === null) {
                $actor = User::query()->create([
                    'name' => 'Gateway service '.$profile->provider,
                    'email' => $email,
                    'password' => Hash::make(Str::random(64)),
                    'email_verified_at' => now(),
                    'platform_role' => null,
                    'status' => 'active',
                ]);
            } elseif ($actor->status !== 'active' || $actor->isPlatformIdentity()) {
                throw ValidationException::withMessages(['service_actor' => 'Existing gateway actor is unavailable.']);
            }

            $membership = TenantMembership::query()->where('tenant_id', $tenantId)->where('user_id', $actor->getKey())->lockForUpdate()->first();
            if ($membership === null) {
                $membership = TenantMembership::query()->create([
                    'tenant_id' => $tenantId,
                    'user_id' => $actor->getKey(),
                    'role_key' => 'finance_gateway_worker',
                    'permissions' => ['finance.gateway_events.ingest'],
                    'status' => 'active',
                    'accepted_at' => now(),
                ]);
            } elseif ($membership->role_key !== 'finance_gateway_worker'
                || $membership->status !== 'active'
                || $membership->getAttribute('permissions') !== ['finance.gateway_events.ingest']) {
                throw ValidationException::withMessages(['service_actor' => 'Existing membership does not match gateway worker contract.']);
            }

            $actor->tokens()->delete();
            $abilities = ['tenant:'.$tenantId, 'tenant:access', 'finance.gateway_events.ingest'];
            sort($abilities);
            $expiresAt = CarbonImmutable::now()->addMinutes((int) config('sanctum.expiration', 60));
            $issued = $actor->createToken('gateway-profile-'.$profile->getKey(), $abilities, $expiresAt);
            $profile->forceFill(['system_actor_id' => $actor->getKey()])->save();
            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $administrator->getKey(),
                'action' => 'finance.gateway.service_actor.issued',
                'aggregate_type' => 'payment_gateway_profile',
                'aggregate_id' => $profile->getKey(),
                'after' => ['service_actor_id' => $actor->getKey(), 'configuration_version' => $version,
                    'token_ability_hash' => hash('sha256', json_encode($abilities, JSON_THROW_ON_ERROR))],
                'occurred_at' => now(),
            ]);

            return ['actor' => $actor, 'token' => $issued->plainTextToken,
                'expires_at' => $expiresAt->toIso8601String(), 'abilities' => $abilities];
        }, attempts: 3);
    }
}
