<?php

namespace App\Domain\Identity\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Identity\Models\TenantRole;
use App\Domain\Identity\Support\IdentityEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class ProvisionOperationsRoleProfiles
{
    /** @var array<string, array{name: string, permissions: list<string>}> */
    public const PROFILES = [
        'front_office_gate_operator' => [
            'name' => 'Front Office Gate Operator',
            'permissions' => ['operations.front_office.read', 'operations.front_office.visits.register', 'operations.front_office.visits.transition'],
        ],
        'front_office_call_operator' => [
            'name' => 'Front Office Call Operator',
            'permissions' => ['operations.front_office.calls.read', 'operations.front_office.calls.register'],
        ],
        'sports_register_manager' => [
            'name' => 'Sports Register Manager',
            'permissions' => ['sports.registers.read', 'sports.registers.create', 'sports.registers.update', 'sports.registers.delete'],
        ],
        'library_category_manager' => [
            'name' => 'Library Category Manager',
            'permissions' => ['operations.library.read', 'operations.library.categories.manage'],
        ],
    ];

    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array<string, array{role:TenantRole,created:bool}> */
    public function handle(User $actor): array
    {
        Gate::forUser($actor)->authorize('identity.roles.manage');
        $tenantId = $this->tenantContext->tenantId();

        return DB::transaction(function () use ($actor, $tenantId): array {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$tenantId.':operations-role-profiles']);
            $provisioned = [];

            foreach (self::PROFILES as $roleKey => $profile) {
                $role = TenantRole::query()->where('role_key', $roleKey)->lockForUpdate()->first();
                if ($role) {
                    $provisioned[$roleKey] = ['role' => $role, 'created' => false];

                    continue;
                }

                $permissions = $profile['permissions'];
                sort($permissions);
                $role = TenantRole::query()->create([
                    'role_key' => $roleKey,
                    'name' => $profile['name'],
                    'permissions' => $permissions,
                    'version' => 1,
                    'is_privileged' => IdentityEvidence::isPrivileged($roleKey, $permissions),
                    'is_system' => true,
                    'status' => 'active',
                    'updated_by_hash' => IdentityEvidence::actorHash($actor),
                ]);
                AuditEvent::query()->create([
                    'tenant_id' => $tenantId,
                    'actor_id' => $actor->getKey(),
                    'action' => 'identity.roles.operations_profile_provisioned',
                    'aggregate_type' => 'tenant_role',
                    'aggregate_id' => $role->getKey(),
                    'after' => ['role_key' => $roleKey, 'permissions' => $permissions],
                    'metadata' => [],
                    'occurred_at' => now(),
                ]);
                $provisioned[$roleKey] = ['role' => $role, 'created' => true];
            }

            return $provisioned;
        }, attempts: 3);
    }
}
