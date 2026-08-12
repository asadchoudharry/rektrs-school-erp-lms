<?php

namespace App\Support\Tenancy;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class PostgresTenantScope
{
    private bool $active = false;

    public function __construct(
        private readonly ConnectionInterface $database,
    ) {}

    public function activate(string $tenantId): void
    {
        if (! Str::isUuid($tenantId)) {
            throw new InvalidArgumentException('A valid tenant UUID is required.');
        }

        if ($this->database->getDriverName() !== 'pgsql') {
            throw new InvalidArgumentException('Tenant runtime acceptance requires PostgreSQL.');
        }

        $this->database->statement(
            "select set_config('app.tenant_id', ?, false)",
            [$tenantId],
        );
        $this->active = true;
    }

    public function clear(): void
    {
        if ($this->database->getDriverName() === 'pgsql' && $this->active) {
            $this->database->statement(
                "select set_config('app.tenant_id', '', false)",
            );
        }

        $this->active = false;
    }
}
