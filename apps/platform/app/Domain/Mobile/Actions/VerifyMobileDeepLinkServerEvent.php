<?php

namespace App\Domain\Mobile\Actions;

use App\Domain\Mobile\Models\MobileDeepLinkHandoff;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class VerifyMobileDeepLinkServerEvent
{
    public function handle(User $actor, MobileDeepLinkHandoff $handoff, string $serverEventHash): MobileDeepLinkHandoff
    {
        Gate::forUser($actor)->authorize('mobile.deep-links.verify-server-event');
        if (! preg_match('/^[a-f0-9]{64}$/', $serverEventHash)) {
            throw ValidationException::withMessages(['server_event_hash' => 'Signed provider event evidence is required.']);
        }

        return DB::transaction(function () use ($handoff, $serverEventHash): MobileDeepLinkHandoff {
            $locked = MobileDeepLinkHandoff::query()->lockForUpdate()->findOrFail($handoff->getKey());
            if ($locked->status === 'consumed') {
                if ($locked->server_event_hash !== $serverEventHash || $locked->truth_source !== 'server_webhook') {
                    throw ValidationException::withMessages(['handoff' => 'Consumed handoff evidence cannot be replaced.']);
                }

                return $locked;
            }
            if ($locked->expires_at->isPast()) {
                $locked->forceFill(['status' => 'expired'])->save();
                throw ValidationException::withMessages(['handoff' => 'Mobile deep-link handoff has expired.']);
            }

            $locked->forceFill([
                'server_event_hash' => $serverEventHash,
                'truth_source' => 'server_webhook',
                'status' => 'consumed',
                'consumed_at' => now(),
            ])->save();

            return $locked->refresh();
        }, attempts: 3);
    }
}
