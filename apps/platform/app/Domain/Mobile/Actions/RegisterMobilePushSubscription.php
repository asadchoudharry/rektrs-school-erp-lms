<?php

namespace App\Domain\Mobile\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Mobile\Models\MobileDeviceInstallation;
use App\Domain\Mobile\Models\MobilePushSubscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RegisterMobilePushSubscription
{
    /** @param array<string, mixed> $input
     * @return array{subscription:MobilePushSubscription,replayed:bool}
     */
    public function handle(User $actor, MobileDeviceInstallation $installation, array $input): array
    {
        Gate::forUser($actor)->authorize('mobile.push.manage');
        if ((string) $installation->user_id !== (string) $actor->getKey() || $installation->revoked_at !== null) {
            throw ValidationException::withMessages(['installation' => 'Mobile installation is not active for this user.']);
        }

        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);

        return DB::transaction(function () use ($input, $installation, $context, $institutionId): array {
            $existing = MobilePushSubscription::query()
                ->where('subscription_key', $input['subscription_key'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (
                    $existing->token_reference_hash !== $input['token_reference_hash']
                    || $existing->token_secret_reference !== $input['token_secret_reference']
                    || $existing->provider !== $input['provider']
                    || $existing->consent_basis !== $input['consent_basis']
                    || $existing->locale !== $input['locale']
                ) {
                    throw ValidationException::withMessages([
                        'subscription_key' => 'Push subscription identity was replayed with different provider evidence.',
                    ]);
                }

                return ['subscription' => $existing, 'replayed' => true];
            }

            return [
                'subscription' => MobilePushSubscription::query()->create([
                    'institution_id' => $institutionId,
                    'campus_id' => $context->campusId(),
                    'mobile_device_installation_id' => $installation->getKey(),
                    ...$input,
                    'status' => 'active',
                    'verified_at' => now(),
                ]),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
