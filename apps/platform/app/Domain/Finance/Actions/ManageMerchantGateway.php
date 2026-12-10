<?php

namespace App\Domain\Finance\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Finance\Models\PaymentGatewayProfile;
use App\Domain\Finance\Support\GatewayCredentialVault;
use App\Domain\Finance\Support\MerchantGatewayRegistry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ManageMerchantGateway
{
    public function __construct(private readonly MerchantGatewayRegistry $registry) {}

    /**
     * Operates on an existing provisioned merchant profile.
     * Credential provisioning belongs to the later settings integration.
     */
    public function transition(User $actor, string $id, int $version, string $operation): PaymentGatewayProfile
    {
        Gate::forUser($actor)->authorize('finance.gateways.manage');
        $context = app(TenantContext::class);
        $institution = $context->institutionId() ?? throw ValidationException::withMessages([
            'context' => 'Institution context is required.',
        ]);

        return DB::transaction(function () use ($actor, $id, $version, $operation, $institution, $context): PaymentGatewayProfile {
            $profile = PaymentGatewayProfile::query()->whereKey($id)
                ->where('institution_id', $institution)->lockForUpdate()->firstOrFail();

            if ($profile->campus_id !== null && $profile->campus_id !== $context->campusId()) {
                throw ValidationException::withMessages(['profile' => 'Gateway profile is outside the active campus.']);
            }
            if ((int) $profile->configuration_version !== $version) {
                throw ValidationException::withMessages(['configuration_version' => 'Gateway configuration has changed.']);
            }
            if ($profile->mode !== 'sandbox' && $operation !== 'disable') {
                throw ValidationException::withMessages(['mode' => 'Production gateway activation is not authorized.']);
            }
            $before = ['status' => $profile->status, 'configuration_version' => $version];
            if (in_array($operation, ['verify', 'enable'], true) && ! app(GatewayCredentialVault::class)->configured($profile)) {
                throw ValidationException::withMessages(['profile' => 'Merchant credentials and service actor must be provisioned first.']);
            }
            switch ($operation) {
                case 'invalidate':
                case 'rotate':
                    $profile->forceFill(['status' => 'disabled', 'verified_at' => null, 'configuration_version' => $version + 1]);
                    break;
                case 'verify':
                    if ($profile->status !== 'disabled' || ! $this->registry->adapter((string) $profile->provider)->verifyConfiguration($profile)) {
                        throw ValidationException::withMessages(['profile' => 'Merchant configuration verification failed.']);
                    }
                    $profile->forceFill(['verified_at' => now()]);
                    break;
                case 'enable':
                    if ($profile->status !== 'disabled' || $profile->verified_at === null) {
                        throw ValidationException::withMessages(['profile' => 'Verify the current sandbox configuration first.']);
                    }
                    $this->registry->adapter((string) $profile->provider);
                    $profile->forceFill(['status' => 'active']);
                    break;
                case 'disable':
                    $profile->forceFill(['status' => 'disabled', 'verified_at' => null]);
                    break;
                default:
                    throw ValidationException::withMessages(['operation' => 'Unsupported gateway operation.']);
            }
            $profile->save();
            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'finance.gateway.'.$operation,
                'aggregate_type' => 'payment_gateway_profile',
                'aggregate_id' => $profile->getKey(),
                'before' => $before,
                'after' => ['status' => $profile->status, 'configuration_version' => $profile->configuration_version],
                'occurred_at' => now(),
            ]);

            return $profile;
        }, attempts: 3);
    }
}
