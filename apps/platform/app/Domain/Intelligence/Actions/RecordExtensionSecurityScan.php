<?php

namespace App\Domain\Intelligence\Actions;

use App\Domain\Intelligence\Models\ExtensionPackage;
use App\Domain\Intelligence\Models\ExtensionSecurityScan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RecordExtensionSecurityScan
{
    /** @param array<string, mixed> $input
     * @return array{scan:ExtensionSecurityScan,replayed:bool}
     */
    public function handle(User $actor, ExtensionPackage $package, array $input): array
    {
        Gate::forUser($actor)->authorize('extensions.security_scans.record');

        return DB::transaction(function () use ($actor, $package, $input): array {
            if ($package->status !== 'quarantined') {
                throw ValidationException::withMessages(['package' => 'Security scans run only inside extension quarantine.']);
            }

            $existing = ExtensionSecurityScan::query()->where('scan_key', $input['scan_key'])->lockForUpdate()->first();
            if ($existing) {
                if (! hash_equals($existing->findings_checksum, $input['findings_checksum'])) {
                    throw ValidationException::withMessages(['scan_key' => 'Security scan identity was replayed with different findings.']);
                }

                return ['scan' => $existing, 'replayed' => true];
            }

            $passed = $input['signature_valid'] === true
                && $input['malware_status'] === 'clean'
                && $input['sandbox_status'] === 'passed'
                && $input['network_policy'] === 'denied'
                && in_array($input['filesystem_policy'], ['read_only', 'isolated_write'], true);

            return [
                'scan' => ExtensionSecurityScan::query()->create([
                    'extension_package_id' => $package->getKey(),
                    ...$input,
                    'status' => $passed ? 'passed' : 'blocked',
                    'scanned_by' => $actor->getKey(),
                    'scanned_at' => now(),
                ]),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
