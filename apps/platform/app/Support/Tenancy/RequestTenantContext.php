<?php

namespace App\Support\Tenancy;

use App\Contracts\Tenancy\TenantContext;
use LogicException;

final class RequestTenantContext implements TenantContext
{
    private ?string $tenantId = null;

    private ?string $institutionId = null;

    private ?string $campusId = null;

    private ?string $academicSessionId = null;

    public function initialize(
        string $tenantId,
        ?string $institutionId = null,
        ?string $campusId = null,
        ?string $academicSessionId = null,
    ): void {
        if ($this->tenantId !== null && $this->tenantId !== $tenantId) {
            throw new LogicException('Tenant context cannot be switched inside one request.');
        }

        $this->tenantId = $tenantId;
        $this->institutionId = $institutionId;
        $this->campusId = $campusId;
        $this->academicSessionId = $academicSessionId;
    }

    public function tenantId(): string
    {
        return $this->tenantId
            ?? throw new LogicException('Tenant context is required.');
    }

    public function institutionId(): ?string
    {
        return $this->institutionId;
    }

    public function campusId(): ?string
    {
        return $this->campusId;
    }

    public function academicSessionId(): ?string
    {
        return $this->academicSessionId;
    }

    public function clear(): void
    {
        $this->tenantId = null;
        $this->institutionId = null;
        $this->campusId = null;
        $this->academicSessionId = null;
    }
}

