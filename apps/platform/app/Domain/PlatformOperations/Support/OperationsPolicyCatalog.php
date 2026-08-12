<?php

namespace App\Domain\PlatformOperations\Support;

use Illuminate\Validation\ValidationException;

final class OperationsPolicyCatalog
{
    /** @var array<string,array{availability_basis_points:int,p95_latency_ms:int}> */
    private const SERVICE_POLICIES = [
        'web_application' => ['availability_basis_points' => 9990, 'p95_latency_ms' => 350],
        'core_api' => ['availability_basis_points' => 9990, 'p95_latency_ms' => 400],
        'background_jobs' => ['availability_basis_points' => 9950, 'p95_latency_ms' => 60000],
        'realtime_gateway' => ['availability_basis_points' => 9950, 'p95_latency_ms' => 500],
        'object_storage' => ['availability_basis_points' => 9990, 'p95_latency_ms' => 500],
    ];

    /** @var array<string,array{depth:int,oldest_age_seconds:int}> */
    private const QUEUE_POLICIES = [
        'critical' => ['depth' => 100, 'oldest_age_seconds' => 60],
        'default' => ['depth' => 1000, 'oldest_age_seconds' => 300],
        'reports' => ['depth' => 500, 'oldest_age_seconds' => 900],
        'communications' => ['depth' => 2000, 'oldest_age_seconds' => 600],
    ];

    public const ACTION_TYPES = [
        'queue_replay',
        'webhook_replay',
        'cache_purge',
        'tenant_restore',
        'maintenance_mode',
    ];

    /** @return array{availability_basis_points:int,p95_latency_ms:int} */
    public static function service(string $key): array
    {
        if (! array_key_exists($key, self::SERVICE_POLICIES)) {
            throw ValidationException::withMessages(['service_key' => 'Unknown service policy key.']);
        }

        return self::SERVICE_POLICIES[$key];
    }

    /** @return array{depth:int,oldest_age_seconds:int} */
    public static function queue(string $key): array
    {
        if (! array_key_exists($key, self::QUEUE_POLICIES)) {
            throw ValidationException::withMessages(['queue_key' => 'Unknown queue policy key.']);
        }

        return self::QUEUE_POLICIES[$key];
    }

    public static function assertAction(string $actionType): void
    {
        if (! in_array($actionType, self::ACTION_TYPES, true)) {
            throw ValidationException::withMessages(['action_type' => 'Operational action is not allowlisted.']);
        }
    }
}
