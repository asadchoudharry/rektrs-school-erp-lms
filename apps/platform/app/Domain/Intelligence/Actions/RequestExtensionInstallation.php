<?php

namespace App\Domain\Intelligence\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Intelligence\Models\ExtensionInstallation;
use App\Domain\Intelligence\Models\ExtensionPackage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RequestExtensionInstallation
{
    /** @param array<string, mixed> $input
     * @return array{installation:ExtensionInstallation,replayed:bool}
     */
    public function handle(User $actor, ExtensionPackage $package, array $input): array
    {
        Gate::forUser($actor)->authorize('extensions.installations.request');
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);

        return DB::transaction(function () use ($actor, $package, $input, $context, $institutionId): array {
            if ($package->status !== 'verified') {
                throw ValidationException::withMessages(['package' => 'Only a verified package may request installation.']);
            }
            if (array_diff($input['granted_permissions'], $package->requested_permissions) !== []) {
                throw ValidationException::withMessages(['granted_permissions' => 'Granted permissions cannot exceed the verified manifest.']);
            }

            $existing = ExtensionInstallation::query()->where('installation_key', $input['installation_key'])->lockForUpdate()->first();
            if ($existing) {
                if (! hash_equals($existing->configuration_checksum, $input['configuration_checksum'])) {
                    throw ValidationException::withMessages(['installation_key' => 'Installation identity was replayed with different configuration.']);
                }

                return ['installation' => $existing, 'replayed' => true];
            }

            return [
                'installation' => ExtensionInstallation::query()->create([
                    'institution_id' => $institutionId,
                    'campus_id' => $context->campusId(),
                    'extension_package_id' => $package->getKey(),
                    'installation_key' => $input['installation_key'],
                    'configuration_checksum' => $input['configuration_checksum'],
                    'granted_permissions' => $input['granted_permissions'],
                    'status' => 'pending',
                    'requested_by' => $actor->getKey(),
                ]),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
