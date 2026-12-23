<?php

declare(strict_types=1);

namespace App\Domain\Finance\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Finance\Models\PaymentGatewayCredentialToken;
use App\Domain\Finance\Models\PaymentGatewayProfile;
use App\Domain\Finance\Support\GatewayCredentialVault;
use App\Domain\Identity\Models\TenantMembership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ProvisionMerchantCredentials
{
    public function handle(User $actor, string $id, int $version, string $credentialToken, string $serviceActor): PaymentGatewayProfile
    {
        Gate::forUser($actor)->authorize('finance.gateways.manage');
        $context = app(TenantContext::class);
        $institution = $context->institutionId() ?? throw ValidationException::withMessages(['context' => 'Institution required.']);

        return DB::transaction(function () use ($actor, $id, $version, $credentialToken, $serviceActor, $context, $institution): PaymentGatewayProfile {
            $profile = PaymentGatewayProfile::query()->whereKey($id)->where('institution_id', $institution)
                ->where(function ($query) use ($context): void {
                    $query->whereNull('campus_id')->orWhere('campus_id', $context->campusId());
                })->lockForUpdate()->firstOrFail();
            abort_if((int) $profile->configuration_version !== $version, 409, 'Configuration changed.');
            abort_unless($profile->mode === 'sandbox' && $profile->status === 'disabled', 422, 'Only disabled sandbox configuration is supported.');

            $membership = TenantMembership::query()
                ->where('tenant_id', $context->tenantId())
                ->where('user_id', $serviceActor)
                ->where('status', 'active')->where('role_key', 'finance_gateway_worker')->lockForUpdate()->first();
            if ($membership === null) {
                throw ValidationException::withMessages(['service_actor_id' => 'An active dedicated gateway worker membership is required.']);
            }
            $permissions = $membership->getAttribute('permissions');
            if (! is_array($permissions) || count($permissions) !== 1 || $permissions[0] !== 'finance.gateway_events.ingest') {
                throw ValidationException::withMessages(['service_actor_id' => 'The gateway worker must have only the event-ingest permission.']);
            }
            $worker = User::query()->find($serviceActor);
            if ($worker === null || $worker->getKey() === $actor->getKey()
                || $worker->isPlatformIdentity() || $worker->status !== 'active') {
                throw ValidationException::withMessages(['service_actor_id' => 'An independent active dedicated gateway worker is required.']);
            }

            $credential = PaymentGatewayCredentialToken::query()->whereKey($credentialToken)
                ->where('tenant_id', $context->tenantId())->where('institution_id', $institution)
                ->where('payment_gateway_profile_id', $profile->getKey())->where('status', 'active')->lockForUpdate()->first();
            if ($credential === null || $credential->expires_at === null || $credential->expires_at->isPast()) {
                throw ValidationException::withMessages(['credential_token' => 'Credential token is invalid, expired or outside this profile.']);
            }
            $payload = $credential->getAttribute('encrypted_payload');
            if (! is_array($payload) || ! isset($payload['merchant'], $payload['secret']) || ! is_string($payload['merchant']) || ! is_string($payload['secret'])) {
                throw ValidationException::withMessages(['credential_token' => 'Credential payload is invalid.']);
            }
            $previousCredentials = app(GatewayCredentialVault::class)->resolve($profile);
            if ($previousCredentials === null && $profile->provider === 'sendqon') {
                $previousCredentials = $profile->decryptedCredentials();
            }
            if ($previousCredentials !== null && hash_equals((string) ($previousCredentials['secret'] ?? ''), $payload['secret'])) {
                throw ValidationException::withMessages(['secret' => 'Replacement credentials must contain a different secret.']);
            }

            $oldReference = $profile->secret_reference;
            if (Str::isUuid($oldReference)) {
                PaymentGatewayCredentialToken::query()->whereKey($oldReference)->where('payment_gateway_profile_id', $profile->getKey())->where('institution_id', $institution)->update(['status' => 'revoked', 'revoked_at' => now()]);
            }
            $credential->forceFill(['status' => 'consumed'])->save();
            $profile->forceFill([
                'merchant_reference_hash' => hash('sha256', $payload['merchant']),
                'secret_reference' => $credential->getKey(),
                'encrypted_credentials' => null,
                'system_actor_id' => $worker->getKey(),
                'status' => 'disabled',
                'verified_at' => null,
                'configuration_version' => $version + 1,
            ])->save();

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'finance.gateway.credentials_replaced',
                'aggregate_type' => 'payment_gateway_profile',
                'aggregate_id' => $profile->getKey(),
                'before' => ['configuration_version' => $version],
                'after' => ['configuration_version' => $version + 1, 'status' => 'disabled'],
                'occurred_at' => now(),
            ]);

            return $profile;
        }, attempts: 3);
    }
}
