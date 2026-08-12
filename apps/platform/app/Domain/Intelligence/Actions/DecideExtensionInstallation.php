<?php

namespace App\Domain\Intelligence\Actions;

use App\Domain\Intelligence\Models\ExtensionInstallation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class DecideExtensionInstallation
{
    public function handle(User $actor, ExtensionInstallation $installation, string $decision): ExtensionInstallation
    {
        Gate::forUser($actor)->authorize('extensions.installations.approve');

        return DB::transaction(function () use ($actor, $installation, $decision): ExtensionInstallation {
            $locked = ExtensionInstallation::query()->whereKey($installation->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['decision' => 'Only a pending extension installation may be decided.']);
            }
            if ((string) $locked->requested_by === (string) $actor->getKey()) {
                throw ValidationException::withMessages(['decision' => 'Maker-checker requires a different installation approver.']);
            }

            $locked->forceFill([
                'status' => $decision,
                'decided_by' => $actor->getKey(),
                'decided_at' => now(),
            ])->save();

            return $locked->refresh();
        }, attempts: 3);
    }
}
