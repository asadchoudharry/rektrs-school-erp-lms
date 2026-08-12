<?php

namespace App\Domain\Mobile\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Mobile\Models\MobileDeepLinkHandoff;
use App\Domain\Mobile\Models\MobileDeviceInstallation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class CreateMobileDeepLinkHandoff
{
    private const ALLOWED_ROUTES = [
        'payment.intent',
        'live.session',
        'document.view',
    ];

    /** @param array<string, mixed> $input
     * @return array{handoff:MobileDeepLinkHandoff,replayed:bool}
     */
    public function handle(User $actor, MobileDeviceInstallation $installation, array $input): array
    {
        Gate::forUser($actor)->authorize('mobile.deep-links.create');
        $this->assertOwnedInstallation($actor, $installation);
        if (! in_array($input['route_name'], self::ALLOWED_ROUTES, true)) {
            throw ValidationException::withMessages(['route_name' => 'Mobile deep-link route is not allowlisted.']);
        }

        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);

        return DB::transaction(function () use ($input, $installation, $context, $institutionId): array {
            $existing = MobileDeepLinkHandoff::query()
                ->where('handoff_key', $input['handoff_key'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (
                    $existing->route_name !== $input['route_name']
                    || $existing->subject_reference_hash !== $input['subject_reference_hash']
                    || $existing->request_checksum !== $input['request_checksum']
                ) {
                    throw ValidationException::withMessages([
                        'handoff_key' => 'Mobile deep-link identity was replayed with different evidence.',
                    ]);
                }

                return ['handoff' => $existing, 'replayed' => true];
            }

            return [
                'handoff' => MobileDeepLinkHandoff::query()->create([
                    'institution_id' => $institutionId,
                    'campus_id' => $context->campusId(),
                    'mobile_device_installation_id' => $installation->getKey(),
                    ...$input,
                    'truth_source' => 'server_pending',
                    'status' => 'pending',
                ]),
                'replayed' => false,
            ];
        }, attempts: 3);
    }

    private function assertOwnedInstallation(User $actor, MobileDeviceInstallation $installation): void
    {
        if ((string) $installation->user_id !== (string) $actor->getKey() || $installation->revoked_at !== null) {
            throw ValidationException::withMessages(['installation' => 'Mobile installation is not active for this user.']);
        }
    }
}
