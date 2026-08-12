<?php

namespace App\Domain\Identity\Support;

use App\Contracts\Tenancy\TenantContext;
use App\Models\User;

final class IdentityEvidence
{
    /** @var list<string> */
    private const PRIVILEGED_PREFIXES = [
        'identity.',
        'finance.',
        'exams.results.',
        'extensions.',
        'release.',
    ];

    public static function actorHash(User $actor): string
    {
        return hash('sha256', app(TenantContext::class)->tenantId().':'.$actor->getKey());
    }

    /** @param list<string> $permissions */
    public static function isPrivileged(string $roleKey, array $permissions): bool
    {
        if (in_array($roleKey, ['tenant_owner', 'tenant_admin', 'finance_admin', 'release_manager'], true)) {
            return true;
        }

        foreach ($permissions as $permission) {
            if ($permission === '*') {
                return true;
            }

            foreach (self::PRIVILEGED_PREFIXES as $prefix) {
                if (str_starts_with($permission, $prefix)) {
                    return true;
                }
            }
        }

        return false;
    }
}
