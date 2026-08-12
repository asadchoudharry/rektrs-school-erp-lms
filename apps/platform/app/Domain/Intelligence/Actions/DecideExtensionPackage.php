<?php

namespace App\Domain\Intelligence\Actions;

use App\Domain\Intelligence\Models\ExtensionPackage;
use App\Domain\Intelligence\Models\ExtensionSecurityScan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class DecideExtensionPackage
{
    public function handle(User $actor, ExtensionPackage $package, string $decision): ExtensionPackage
    {
        Gate::forUser($actor)->authorize('extensions.packages.verify');

        return DB::transaction(function () use ($actor, $package, $decision): ExtensionPackage {
            $locked = ExtensionPackage::query()->whereKey($package->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'quarantined') {
                throw ValidationException::withMessages(['decision' => 'Only a quarantined extension package may be verified.']);
            }
            if ((string) $locked->submitted_by === (string) $actor->getKey()) {
                throw ValidationException::withMessages(['decision' => 'Maker-checker requires a different extension verifier.']);
            }
            if ($decision === 'verified') {
                $passedScan = ExtensionSecurityScan::query()
                    ->where('extension_package_id', $locked->getKey())
                    ->where('status', 'passed')
                    ->exists();
                if (! $passedScan) {
                    throw ValidationException::withMessages(['decision' => 'Verification requires a passed signature, malware and isolated sandbox scan.']);
                }
            }

            $locked->forceFill([
                'status' => $decision,
                'verified_by' => $actor->getKey(),
                'verified_at' => now(),
            ])->save();

            return $locked->refresh();
        }, attempts: 3);
    }
}
