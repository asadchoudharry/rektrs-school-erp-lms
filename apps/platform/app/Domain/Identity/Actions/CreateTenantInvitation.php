<?php

namespace App\Domain\Identity\Actions;

use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Identity\Models\TenantInvitation;
use App\Domain\Identity\Support\IdentityEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CreateTenantInvitation
{
    /**
     * @param  array{invitation_key:string,email:string,role_key:string,permissions:list<string>,expires_at:string}  $input
     * @return array{invitation:TenantInvitation,invitation_token:?string,replayed:bool}
     */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('identity.invitations.manage');

        $permissions = array_values(array_unique($input['permissions']));
        sort($permissions);

        if (in_array('*', $permissions, true) && $input['role_key'] !== 'tenant_owner') {
            throw ValidationException::withMessages([
                'permissions' => 'Wildcard authority is reserved for the protected tenant-owner role.',
            ]);
        }

        return DB::transaction(function () use ($actor, $input, $permissions): array {
            $existing = TenantInvitation::query()
                ->where('invitation_key', $input['invitation_key'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                $sameRecipient = hash_equals(
                    $existing->recipient_email_hash,
                    hash('sha256', Str::lower($input['email'])),
                );
                $samePermissions = hash_equals(
                    hash('sha256', json_encode($existing->permissions, JSON_THROW_ON_ERROR)),
                    hash('sha256', json_encode($permissions, JSON_THROW_ON_ERROR)),
                );
                if (! $sameRecipient || ! $samePermissions || $existing->role_key !== $input['role_key']) {
                    throw ValidationException::withMessages([
                        'invitation_key' => 'Invitation key was replayed with different recipient or authority.',
                    ]);
                }

                return ['invitation' => $existing, 'invitation_token' => null, 'replayed' => true];
            }

            $plainToken = bin2hex(random_bytes(32));
            $invitation = TenantInvitation::query()->create([
                'invitation_key' => $input['invitation_key'],
                'recipient_email_hash' => hash('sha256', Str::lower($input['email'])),
                'token_hash' => hash('sha256', $plainToken),
                'role_key' => $input['role_key'],
                'permissions' => $permissions,
                'status' => 'pending',
                'invited_by_hash' => IdentityEvidence::actorHash($actor),
                'mfa_required' => IdentityEvidence::isPrivileged($input['role_key'], $permissions),
                'expires_at' => $input['expires_at'],
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $invitation->tenant_id,
                'actor_id' => $actor->getKey(),
                'action' => 'identity.invitation.created',
                'aggregate_type' => 'tenant_invitation',
                'aggregate_id' => $invitation->getKey(),
                'after' => [
                    'role_key' => $invitation->role_key,
                    'mfa_required' => $invitation->mfa_required,
                    'status' => $invitation->status,
                ],
                'metadata' => [
                    'recipient_email_hash' => $invitation->recipient_email_hash,
                    'permissions_checksum' => hash('sha256', json_encode($permissions, JSON_THROW_ON_ERROR)),
                ],
                'occurred_at' => now(),
            ]);

            return ['invitation' => $invitation, 'invitation_token' => $plainToken, 'replayed' => false];
        }, attempts: 3);
    }
}
