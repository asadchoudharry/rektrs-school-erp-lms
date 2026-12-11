<?php

namespace App\Domain\Identity\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Identity\Models\TenantRole;
use App\Domain\Identity\Support\IdentityEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class ProvisionHostelRoleProfiles
{
    /** @var array<string, array{name: string, permissions: list<string>}> */
    public const PROFILES = [
        'hostel_manager' => [
            'name' => 'Hostel Manager',
            'permissions' => [
                'operations.hostel.read',
                'operations.hostel.allocate',
                'operations.hostel.leave.decide',
                'operations.hostel.fees.read',
                'operations.hostel.fees.manage',
                'operations.hostel.fees.bill',
                'operations.hostel.fees.collect',
                'operations.hostel.visitors.read',
                'operations.hostel.visitors.register',
                'operations.hostel.visitors.transition',
            ],
        ],
        'hostel_warden' => [
            'name' => 'Hostel Warden',
            'permissions' => [
                'operations.hostel.read',
                'operations.hostel.visitors.read',
                'operations.hostel.visitors.register',
                'operations.hostel.visitors.transition',
            ],
        ],
        'hostel_security_desk' => [
            'name' => 'Hostel Security Desk',
            'permissions' => [
                'operations.hostel.visitors.read',
                'operations.hostel.visitors.register',
                'operations.hostel.visitors.transition',
            ],
        ],
    ];

    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array<string, array{role:TenantRole,created:bool}> */
    public function handle(User $actor): array
    {
        Gate::forUser($actor)->authorize('identity.roles.manage');
        $tenantId = $this->tenantContext->tenantId();

        return DB::transaction(function () use ($actor, $tenantId): array {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$tenantId.':hostel-role-profiles']);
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
                    'action' => 'identity.roles.hostel_profile_provisioned',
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
