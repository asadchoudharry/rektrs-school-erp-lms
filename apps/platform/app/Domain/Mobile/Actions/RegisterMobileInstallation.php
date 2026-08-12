<?php

namespace App\Domain\Mobile\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Mobile\Models\MobileDeviceInstallation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RegisterMobileInstallation
{
    /** @param array<string, mixed> $input
     * @return array{installation:MobileDeviceInstallation,replayed:bool}
     */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('mobile.devices.register');
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);

        return DB::transaction(function () use ($actor, $input, $context, $institutionId): array {
            $existing = MobileDeviceInstallation::query()
                ->where('installation_key', $input['installation_key'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (
                    $existing->device_reference_hash !== $input['device_reference_hash']
                    || $existing->device_public_key_hash !== $input['device_public_key_hash']
                    || $existing->platform !== $input['platform']
                ) {
                    throw ValidationException::withMessages([
                        'installation_key' => 'Mobile installation identity was replayed with different device evidence.',
                    ]);
                }

                return ['installation' => $existing, 'replayed' => true];
            }

            $attested = $input['attestation_status'] === 'passed';

            return [
                'installation' => MobileDeviceInstallation::query()->create([
                    'institution_id' => $institutionId,
                    'campus_id' => $context->campusId(),
                    'user_id' => $actor->getKey(),
                    ...$input,
                    'trust_state' => $attested ? 'trusted' : 'limited',
                    'last_seen_at' => now(),
                ]),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
