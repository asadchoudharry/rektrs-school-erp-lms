<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\TenantRole;
use App\Domain\Identity\Support\IdentityEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class UpsertTenantRole
{
    /**
     * @param  array{role_key:string,name:string,permissions:list<string>,expected_version:?int}  $input
     * @return array{role:TenantRole,created:bool}
     */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('identity.roles.manage');

        $permissions = array_values(array_unique($input['permissions']));
        if ($input['role_key'] === 'teacher' && (in_array('rewards.points.award', $permissions, true) || in_array('rewards.badges.award', $permissions, true))) {
            $permissions = array_values(array_unique([...$permissions, 'rewards.points.read', 'rewards.badges.read', 'rewards.leaderboard.read']));
        }
        sort($permissions);
        if (in_array('*', $permissions, true)) {
            throw ValidationException::withMessages([
                'permissions' => 'Wildcard authority cannot be created through tenant role administration.',
            ]);
        }

        return DB::transaction(function () use ($actor, $input, $permissions): array {
            $role = TenantRole::query()->where('role_key', $input['role_key'])->lockForUpdate()->first();
            $created = $role === null;

            if ($role?->is_system) {
                throw ValidationException::withMessages(['role_key' => 'System roles are immutable.']);
            }

            if ($role && $role->version !== $input['expected_version']) {
                throw ValidationException::withMessages(['expected_version' => 'Role changed since it was loaded.']);
            }

            $attributes = [
                'role_key' => $input['role_key'],
                'name' => $input['name'],
                'permissions' => $permissions,
                'version' => ($role?->version ?? 0) + 1,
                'is_privileged' => IdentityEvidence::isPrivileged($input['role_key'], $permissions),
                'is_system' => false,
                'status' => 'active',
                'updated_by_hash' => IdentityEvidence::actorHash($actor),
            ];

            if ($role) {
                $role->forceFill($attributes)->save();
            } else {
                $role = TenantRole::query()->create($attributes);
            }

            return ['role' => $role, 'created' => $created];
        }, attempts: 3);
    }
}
