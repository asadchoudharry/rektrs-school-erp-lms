<?php

namespace App\Domain\Intelligence\Actions;

use App\Domain\Intelligence\Models\ExtensionPackage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RegisterExtensionPackage
{
    private const ALLOWED_PERMISSIONS = [
        'assessment.results.read',
        'attendance.aggregates.read',
        'extension.events.publish',
        'documents.templates.read',
        'regulatory.exports.prepare',
    ];

    /** @param array<string, mixed> $input
     * @return array{package:ExtensionPackage,replayed:bool}
     */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('extensions.packages.submit');

        return DB::transaction(function () use ($actor, $input): array {
            if (array_diff($input['requested_permissions'], self::ALLOWED_PERMISSIONS) !== []) {
                throw ValidationException::withMessages(['requested_permissions' => 'Extension requested a forbidden permission scope.']);
            }
            $existing = ExtensionPackage::query()->where('package_key', $input['package_key'])->lockForUpdate()->first();
            if ($existing) {
                if (! hash_equals($existing->manifest_checksum, $input['manifest_checksum'])) {
                    throw ValidationException::withMessages(['package_key' => 'Package identity was replayed with a different manifest.']);
                }

                return ['package' => $existing, 'replayed' => true];
            }

            return [
                'package' => ExtensionPackage::query()->create([
                    ...$input,
                    'status' => 'quarantined',
                    'submitted_by' => $actor->getKey(),
                ]),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
