<?php

namespace App\Domain\Mobile\Actions;

use App\Domain\Mobile\Models\MobileMediaUpload;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ReleaseScannedMobileMedia
{
    public function handle(User $actor, MobileMediaUpload $upload, string $scanResult): MobileMediaUpload
    {
        Gate::forUser($actor)->authorize('mobile.media.release');
        if (! in_array($scanResult, ['passed', 'rejected'], true)) {
            throw ValidationException::withMessages(['scan_status' => 'A terminal malware scan result is required.']);
        }

        return DB::transaction(function () use ($upload, $scanResult): MobileMediaUpload {
            $locked = MobileMediaUpload::query()->lockForUpdate()->findOrFail($upload->getKey());
            if ($locked->expires_at->isPast()) {
                $locked->forceFill(['status' => 'expired'])->save();
                throw ValidationException::withMessages(['upload' => 'Mobile upload quarantine has expired.']);
            }

            $locked->forceFill([
                'scan_status' => $scanResult,
                'status' => $scanResult === 'passed' ? 'ready' : 'rejected',
                'released_at' => $scanResult === 'passed' ? now() : null,
            ])->save();

            return $locked->refresh();
        }, attempts: 3);
    }
}
