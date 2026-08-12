<?php

namespace App\Domain\Intelligence\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Intelligence\Models\ExtensionPackage;
use App\Domain\Intelligence\Models\ExtensionSecurityScan;
use App\Domain\Intelligence\Models\InstitutionPackActivation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ActivateInstitutionPack
{
    /** @param array<string, mixed> $input
     * @return array{activation:InstitutionPackActivation,replayed:bool}
     */
    public function handle(User $actor, ExtensionPackage $package, array $input): array
    {
        Gate::forUser($actor)->authorize('extensions.pack_activations.approve');
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);

        return DB::transaction(function () use ($actor, $package, $input, $context, $institutionId): array {
            if (! in_array($package->package_type, ['country_pack', 'specialist_pack'], true) || $package->status !== 'verified') {
                throw ValidationException::withMessages(['package' => 'Only a verified country or specialist pack may be activated.']);
            }
            if ((string) $input['requested_by'] === (string) $actor->getKey()) {
                throw ValidationException::withMessages(['requested_by' => 'Maker-checker requires a different pack approver.']);
            }
            $scanPassed = ExtensionSecurityScan::query()
                ->where('extension_package_id', $package->getKey())
                ->where('status', 'passed')
                ->exists();
            if (! $scanPassed) {
                throw ValidationException::withMessages(['package' => 'Pack activation requires a passed signature, malware and sandbox scan.']);
            }

            $existing = InstitutionPackActivation::query()->where('activation_key', $input['activation_key'])->lockForUpdate()->first();
            if ($existing) {
                if (! hash_equals($existing->configuration_checksum, $input['configuration_checksum'])) {
                    throw ValidationException::withMessages(['activation_key' => 'Pack activation was replayed with different configuration.']);
                }

                return ['activation' => $existing, 'replayed' => true];
            }

            return [
                'activation' => InstitutionPackActivation::query()->create([
                    'institution_id' => $institutionId,
                    'campus_id' => $context->campusId(),
                    'extension_package_id' => $package->getKey(),
                    ...$input,
                    'status' => 'active',
                    'approved_by' => $actor->getKey(),
                    'approved_at' => now(),
                ]),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
