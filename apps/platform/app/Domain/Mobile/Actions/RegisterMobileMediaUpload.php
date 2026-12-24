<?php

namespace App\Domain\Mobile\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Mobile\Models\MobileDeviceInstallation;
use App\Domain\Mobile\Models\MobileMediaUpload;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RegisterMobileMediaUpload
{
    private const ALLOWED_PURPOSES = ['assignment', 'profile_document', 'medical_note', 'service_desk'];

    private const ALLOWED_MIME_TYPES = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];

    /** @param array<string, mixed> $input
     * @return array{upload:MobileMediaUpload,replayed:bool}
     */
    public function handle(User $actor, MobileDeviceInstallation $installation, array $input): array
    {
        Gate::forUser($actor)->authorize('mobile.media.create');
        if ((string) $installation->user_id !== (string) $actor->getKey() || $installation->revoked_at !== null) {
            throw ValidationException::withMessages(['installation' => 'Mobile installation is not active for this user.']);
        }
        if (! in_array($input['purpose'], self::ALLOWED_PURPOSES, true)) {
            throw ValidationException::withMessages(['purpose' => 'Mobile upload purpose is not allowlisted.']);
        }
        if (! in_array($input['mime_type'], self::ALLOWED_MIME_TYPES, true)) {
            throw ValidationException::withMessages(['mime_type' => 'Mobile upload media type is not allowlisted.']);
        }

        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);

        return DB::transaction(function () use ($input, $installation, $context, $institutionId): array {
            $existing = MobileMediaUpload::query()
                ->where('upload_key', $input['upload_key'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (
                    $existing->content_checksum !== $input['content_checksum']
                    || $existing->purpose !== $input['purpose']
                    || $existing->byte_size !== $input['byte_size']
                ) {
                    throw ValidationException::withMessages([
                        'upload_key' => 'Mobile upload identity was replayed with different media evidence.',
                    ]);
                }

                return ['upload' => $existing, 'replayed' => true];
            }

            return [
                'upload' => MobileMediaUpload::query()->create([
                    'institution_id' => $institutionId,
                    'campus_id' => $context->campusId(),
                    'mobile_device_installation_id' => $installation->getKey(),
                    ...$input,
                    'scan_status' => 'pending',
                    'status' => 'quarantined',
                ]),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
