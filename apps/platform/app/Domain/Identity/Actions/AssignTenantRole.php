<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\TenantMembership;
use App\Domain\Identity\Models\TenantRole;
use App\Domain\Identity\Models\TenantRoleAssignmentEvent;
use App\Domain\Identity\Support\IdentityEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class AssignTenantRole
{
    /**
     * @param  array{assignment_key:string,role_key:string,evidence_checksum:string}  $input
     * @return array{membership:TenantMembership,event:TenantRoleAssignmentEvent,replayed:bool}
     */
    public function handle(User $actor, TenantMembership $membership, array $input): array
    {
        Gate::forUser($actor)->authorize('identity.roles.assign');

        return DB::transaction(function () use ($actor, $membership, $input): array {
            $existing = TenantRoleAssignmentEvent::query()
                ->where('assignment_key', $input['assignment_key'])
                ->first();
            if ($existing) {
                if (
                    $existing->tenant_membership_id !== $membership->getKey()
                    || $existing->assigned_role_key !== $input['role_key']
                    || ! hash_equals($existing->evidence_checksum, $input['evidence_checksum'])
                ) {
                    throw ValidationException::withMessages([
                        'assignment_key' => 'Role assignment key was replayed with different authority evidence.',
                    ]);
                }

                return ['membership' => $membership->fresh(), 'event' => $existing, 'replayed' => true];
            }

            $role = TenantRole::query()->where('role_key', $input['role_key'])->where('status', 'active')->firstOrFail();
            if ($role->is_privileged && $membership->user_id === $actor->getKey()) {
                throw ValidationException::withMessages([
                    'role_key' => 'Privileged self-escalation is blocked; a different authorized administrator must assign this role.',
                ]);
            }

            $previousRole = $membership->role_key;
            $needsMfa = $role->is_privileged && $membership->mfa_verified_at === null;
            $membership->forceFill([
                'role_key' => $role->role_key,
                'permissions' => $role->permissions,
                'status' => $needsMfa ? 'pending_mfa' : 'active',
                'mfa_required_at' => $role->is_privileged ? ($membership->mfa_required_at ?? now()) : null,
            ])->save();

            $event = TenantRoleAssignmentEvent::query()->create([
                'assignment_key' => $input['assignment_key'],
                'tenant_membership_id' => $membership->getKey(),
                'tenant_role_id' => $role->getKey(),
                'previous_role_key' => $previousRole,
                'assigned_role_key' => $role->role_key,
                'assigned_by_hash' => IdentityEvidence::actorHash($actor),
                'evidence_checksum' => $input['evidence_checksum'],
                'assigned_at' => now(),
            ]);

            return ['membership' => $membership, 'event' => $event, 'replayed' => false];
        }, attempts: 3);
    }
}
