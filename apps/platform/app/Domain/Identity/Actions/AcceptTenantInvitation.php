<?php

namespace App\Domain\Identity\Actions;

use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Identity\Models\TenantInvitation;
use App\Domain\Identity\Models\TenantMembership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AcceptTenantInvitation
{
    /** @return array{membership:TenantMembership,replayed:bool} */
    public function handle(User $actor, TenantInvitation $invitation, string $plainToken): array
    {
        return DB::transaction(function () use ($actor, $invitation, $plainToken): array {
            $invitation = TenantInvitation::query()
                ->whereKey($invitation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($invitation->status === 'accepted') {
                if (
                    $invitation->accepted_user_id !== $actor->getKey()
                    || ! hash_equals($invitation->token_hash, hash('sha256', $plainToken))
                ) {
                    throw ValidationException::withMessages([
                        'invitation_token' => 'Accepted invitation replay belongs to another identity.',
                    ]);
                }

                return [
                    'membership' => TenantMembership::query()->where('user_id', $actor->getKey())->firstOrFail(),
                    'replayed' => true,
                ];
            }

            if (
                $actor->email_verified_at === null
                ||
                $invitation->status !== 'pending'
                || $invitation->expires_at->isPast()
                || ! hash_equals($invitation->token_hash, hash('sha256', $plainToken))
                || ! hash_equals($invitation->recipient_email_hash, hash('sha256', Str::lower($actor->email)))
            ) {
                throw ValidationException::withMessages([
                    'invitation_token' => 'The invitation is invalid, expired, revoked or belongs to another verified identity.',
                ]);
            }

            if (TenantMembership::query()->where('user_id', $actor->getKey())->exists()) {
                throw ValidationException::withMessages(['invitation_token' => 'An established membership cannot be changed by invitation acceptance.']);
            }

            $membership = TenantMembership::query()->create(
                [
                    'user_id' => $actor->getKey(),
                    'role_key' => $invitation->role_key,
                    'permissions' => $invitation->permissions,
                    'status' => $invitation->mfa_required ? 'pending_mfa' : 'active',
                    'invited_at' => $invitation->created_at,
                    'accepted_at' => now(),
                    'mfa_required_at' => $invitation->mfa_required ? now() : null,
                    'mfa_verified_at' => null,
                ],
            );

            $invitation->forceFill([
                'status' => 'accepted',
                'accepted_user_id' => $actor->getKey(),
                'accepted_at' => now(),
            ])->save();

            AuditEvent::query()->create([
                'tenant_id' => $invitation->tenant_id,
                'actor_id' => $actor->getKey(),
                'action' => 'identity.invitation.accepted',
                'aggregate_type' => 'tenant_membership',
                'aggregate_id' => $membership->getKey(),
                'after' => ['role_key' => $membership->role_key, 'status' => $membership->status],
                'metadata' => ['invitation_id' => $invitation->getKey()],
                'occurred_at' => now(),
            ]);

            return ['membership' => $membership, 'replayed' => false];
        }, attempts: 3);
    }
}
