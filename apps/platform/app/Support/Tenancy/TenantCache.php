<?php

namespace App\Support\Tenancy;

use App\Contracts\Tenancy\TenantContext;
use Illuminate\Contracts\Cache\Repository;

final class TenantCache
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Repository $cache,
    ) {}

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->cache->get($this->key($key), $default);
    }

    public function put(string $key, mixed $value, int $seconds): bool
    {
        return $this->cache->put($this->key($key), $value, $seconds);
    }

    public function forget(string $key): bool
    {
        return $this->cache->forget($this->key($key));
    }

    private function key(string $key): string
    {
        return sprintf(
            'tenant:%s:%s',
            $this->context->tenantId(),
            hash('sha256', $key),
        );
    }
}
