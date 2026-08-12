<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\TenantSupportSession;
use App\Domain\Identity\Support\IdentityEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ApproveTenantSupportSession
{
    /** @return array{session:TenantSupportSession,session_token:?string,replayed:bool} */
    public function handle(User $actor, TenantSupportSession $session, string $evidenceChecksum): array
    {
        Gate::forUser($actor)->authorize('platform.support.approve');

        if ($session->status === 'active') {
            return ['session' => $session, 'session_token' => null, 'replayed' => true];
        }

        $actorHash = IdentityEvidence::actorHash($actor);
        if (
            $session->status !== 'awaiting_platform_approval'
            || $session->approval_expires_at->isPast()
            || $session->requested_by_hash === $actorHash
            || ! hash_equals($session->approval_evidence_checksum, $evidenceChecksum)
        ) {
            throw ValidationException::withMessages([
                'session' => 'Support approval requires current tenant evidence and a separate platform approver.',
            ]);
        }

        return DB::transaction(function () use ($actorHash, $session): array {
            $plainToken = bin2hex(random_bytes(32));
            $session->forceFill([
                'platform_approved_by_hash' => $actorHash,
                'session_token_hash' => hash('sha256', $plainToken),
                'status' => 'active',
                'starts_at' => now(),
                'expires_at' => now()->addMinutes(30),
            ])->save();

            return ['session' => $session, 'session_token' => $plainToken, 'replayed' => false];
        }, attempts: 3);
    }
}
