<?php

namespace App\Domain\PlatformOperations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\PlatformOperations\Support\OperationsEvidence;
use App\Domain\PlatformOperations\Support\OperationsPolicyCatalog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RecordServiceHealthSnapshot
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array{snapshot:object,replayed:bool} */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.operations.observe');
        $tenantId = $this->tenantContext->tenantId();
        $policy = OperationsPolicyCatalog::service($input['service_key']);
        $requestCount = (int) $input['request_count'];
        $successCount = (int) $input['success_count'];
        if ($successCount > $requestCount) {
            throw ValidationException::withMessages([
                'success_count' => 'Success count cannot exceed the server-observed request count.',
            ]);
        }

        $availability = intdiv($successCount * 10000, max(1, $requestCount));
        $errorRate = 10000 - $availability;
        $errorBudget = max(1, 10000 - $policy['availability_basis_points']);
        $burn = intdiv($errorRate * 10000, $errorBudget);
        $status = $availability < $policy['availability_basis_points']
            || (int) $input['p95_latency_ms'] > $policy['p95_latency_ms']
                ? ($burn >= 20000 ? 'fast_burn' : 'degraded')
                : 'healthy';
        $observationHash = OperationsEvidence::referenceHash($input['observation_key']);

        return DB::transaction(function () use (
            $actor,
            $tenantId,
            $input,
            $policy,
            $availability,
            $errorRate,
            $burn,
            $status,
            $observationHash,
        ): array {
            $existing = DB::table('operations_service_health_snapshots')
                ->where('tenant_id', $tenantId)
                ->where('observation_key_hash', $observationHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->source_checksum !== $input['source_checksum']) {
                    throw ValidationException::withMessages([
                        'observation_key' => 'Observation key was replayed with different health evidence.',
                    ]);
                }

                return ['snapshot' => $existing, 'replayed' => true];
            }

            $id = (string) Str::uuid7();
            DB::table('operations_service_health_snapshots')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'observation_key_hash' => $observationHash,
                'service_key' => $input['service_key'],
                'region_key' => $input['region_key'],
                'request_count' => $input['request_count'],
                'success_count' => $input['success_count'],
                'availability_basis_points' => $availability,
                'error_rate_basis_points' => $errorRate,
                'p95_latency_ms' => $input['p95_latency_ms'],
                'target_latency_ms' => $policy['p95_latency_ms'],
                'target_availability_basis_points' => $policy['availability_basis_points'],
                'error_budget_burn_basis_points' => $burn,
                'status' => $status,
                'source_checksum' => $input['source_checksum'],
                'window_starts_at' => $input['window_starts_at'],
                'window_ends_at' => $input['window_ends_at'],
                'observed_at' => $input['observed_at'],
                'created_at' => now(),
            ]);
            $this->audit($actor, $tenantId, $id, 'platform.operations.health.recorded', [
                'service_key' => $input['service_key'],
                'status' => $status,
                'source_checksum' => $input['source_checksum'],
            ]);

            return [
                'snapshot' => DB::table('operations_service_health_snapshots')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }

    private function audit(User $actor, string $tenantId, string $id, string $action, array $after): void
    {
        AuditEvent::query()->create([
            'tenant_id' => $tenantId,
            'actor_id' => $actor->getKey(),
            'action' => $action,
            'aggregate_type' => 'operations_service_health_snapshot',
            'aggregate_id' => $id,
            'after' => $after,
            'occurred_at' => now(),
        ]);
    }
}
