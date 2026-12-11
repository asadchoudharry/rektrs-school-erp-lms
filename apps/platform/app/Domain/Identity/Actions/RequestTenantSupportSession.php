<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\TenantSupportSession;
use App\Domain\Identity\Support\IdentityEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RequestTenantSupportSession
{
    /**
     * @param  array{session_key:string,purpose_code:string,scopes:list<string>,approval_evidence_checksum:string}  $input
     * @return array{session:TenantSupportSession,replayed:bool}
     */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('identity.support.request');

        return DB::transaction(function () use ($actor, $input): array {
            $existing = TenantSupportSession::query()->where('session_key', $input['session_key'])->first();
            if ($existing) {
                $requestedScopes = array_values(array_unique($input['scopes']));
                sort($requestedScopes);
                $existingScopes = $existing->scopes;
                sort($existingScopes);
                if (
                    $existing->purpose_code !== $input['purpose_code']
                    || $existingScopes !== $requestedScopes
                    || ! hash_equals($existing->approval_evidence_checksum, $input['approval_evidence_checksum'])
                ) {
                    throw ValidationException::withMessages([
                        'session_key' => 'Support session key was replayed with different purpose, scope or evidence.',
                    ]);
                }

                return ['session' => $existing, 'replayed' => true];
            }

            $actorHash = IdentityEvidence::actorHash($actor);
            $session = TenantSupportSession::query()->create([
                'session_key' => $input['session_key'],
                'purpose_code' => $input['purpose_code'],
                'scopes' => array_values(array_unique($input['scopes'])),
                'requested_by_hash' => $actorHash,
                'tenant_approved_by_hash' => $actorHash,
                'approval_evidence_checksum' => $input['approval_evidence_checksum'],
                'status' => 'awaiting_platform_approval',
                'approval_expires_at' => now()->addMinutes(15),
            ]);

            return ['session' => $session, 'replayed' => false];
        }, attempts: 3);
    }
}
