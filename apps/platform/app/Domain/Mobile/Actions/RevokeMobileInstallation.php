<?php

namespace App\Domain\Mobile\Actions;

use App\Domain\Mobile\Models\MobileDeviceInstallation;
use App\Domain\Mobile\Models\MobilePushSubscription;
use App\Domain\Mobile\Models\MobileSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RevokeMobileInstallation
{
    public function handle(User $actor, MobileDeviceInstallation $installation): MobileDeviceInstallation
    {
        Gate::forUser($actor)->authorize('mobile.devices.revoke');
        if ((string) $installation->user_id !== (string) $actor->getKey()) {
            throw ValidationException::withMessages(['installation' => 'A user may revoke only their own mobile installation.']);
        }

        return DB::transaction(function () use ($installation): MobileDeviceInstallation {
            $locked = MobileDeviceInstallation::query()->lockForUpdate()->findOrFail($installation->getKey());
            if ($locked->revoked_at !== null) {
                return $locked;
            }

            $now = now();
            $locked->forceFill(['trust_state' => 'revoked', 'revoked_at' => $now])->save();
            MobileSession::query()
                ->where('mobile_device_installation_id', $locked->getKey())
                ->whereNull('revoked_at')
                ->update(['revoked_at' => $now]);
            MobilePushSubscription::query()
                ->where('mobile_device_installation_id', $locked->getKey())
                ->where('status', 'active')
                ->update(['status' => 'revoked', 'revoked_at' => $now]);

            return $locked->refresh();
        }, attempts: 3);
    }
}
