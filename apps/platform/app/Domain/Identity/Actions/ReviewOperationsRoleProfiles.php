<?php

namespace App\Domain\Identity\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Identity\Models\TenantRole;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

final class ReviewOperationsRoleProfiles
{
    /** @return array{tenant_id:string,profiles:list<array<string,mixed>>,drift_count:int} */
    public function handle(User $actor): array
    {
        Gate::forUser($actor)->authorize('identity.roles.manage');

        $expected = [...ProvisionOperationsRoleProfiles::PROFILES, ...ProvisionHostelRoleProfiles::PROFILES];
        ksort($expected);
        $profiles = [];
        $driftCount = 0;

        foreach ($expected as $roleKey => $profile) {
            $role = TenantRole::query()->where('role_key', $roleKey)->first();
            /** @var list<string> $expectedPermissions */
            $expectedPermissions = array_values($profile['permissions']);
            sort($expectedPermissions);
            /** @var list<string> $actualPermissions */
            $actualPermissions = $role !== null ? $role->permissions : [];
            sort($actualPermissions);
            /** @var list<string> $missing */
            $missing = array_values(array_diff($expectedPermissions, $actualPermissions));
            /** @var list<string> $unexpected */
            $unexpected = array_values(array_diff($actualPermissions, $expectedPermissions));
            $drift = $role === null || ! $role->is_system || $role->status !== 'active' || $missing !== [] || $unexpected !== [];
            if ($drift) {
                $driftCount++;
            }
            $profiles[] = [
                'role_key' => $roleKey,
                'name' => $profile['name'],
                'exists' => $role !== null,
                'is_system' => $role !== null && $role->is_system,
                'status' => $role?->status,
                'expected_permissions' => $expectedPermissions,
                'actual_permissions' => $actualPermissions,
                'missing_permissions' => $missing,
                'unexpected_permissions' => $unexpected,
                'drift' => $drift,
            ];
        }

        return [
            'tenant_id' => app(TenantContext::class)->tenantId(),
            'profiles' => $profiles,
            'drift_count' => $driftCount,
        ];
    }
}
