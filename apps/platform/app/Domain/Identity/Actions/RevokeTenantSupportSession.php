<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\TenantSupportSession;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

final class RevokeTenantSupportSession
{
    public function handle(User $actor, TenantSupportSession $session): TenantSupportSession
    {
        if ($actor->platform_role === 'platform_super_admin') {
            Gate::forUser($actor)->authorize('platform.support.approve');
        } else {
            Gate::forUser($actor)->authorize('identity.support.request');
        }

        $session->forceFill([
            'status' => 'revoked',
            'session_token_hash' => null,
            'revoked_at' => now(),
        ])->save();

        return $session;
    }
}
