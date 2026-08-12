<?php

namespace App\Support\Tenancy;

final class TenantSupportAccess
{
    private ?string $approvedTenantId = null;

    public function approve(string $tenantId): void
    {
        $this->approvedTenantId = $tenantId;
    }

    public function allows(string $tenantId): bool
    {
        return $this->approvedTenantId !== null
            && hash_equals($this->approvedTenantId, $tenantId);
    }

    public function clear(): void
    {
        $this->approvedTenantId = null;
    }
}
