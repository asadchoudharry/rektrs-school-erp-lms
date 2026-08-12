<?php

namespace App\Contracts\Tenancy;

interface TenantContext
{
    public function initialize(
        string $tenantId,
        ?string $institutionId = null,
        ?string $campusId = null,
        ?string $academicSessionId = null,
    ): void;

    public function tenantId(): string;

    public function institutionId(): ?string;

    public function campusId(): ?string;

    public function academicSessionId(): ?string;

    public function clear(): void;
}

