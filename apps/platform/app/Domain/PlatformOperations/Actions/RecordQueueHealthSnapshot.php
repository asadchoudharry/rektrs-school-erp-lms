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

final class RecordQueueHealthSnapshot
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array{snapshot:object,replayed:bool} */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.operations.observe');
        $tenantId = $this->tenantContext->tenantId();
        $policy = OperationsPolicyCatalog::queue($input['queue_key']);
        $status = (int) $input['dead_letter_count'] > 0
            ? 'blocked'
            : ((int) $input['queue_depth'] > $policy['depth']
                || (int) $input['oldest_age_seconds'] > $policy['oldest_age_seconds']
                    ? 'degraded'
                    : 'healthy');
        $observationHash = OperationsEvidence::referenceHash($input['observation_key']);

        return DB::transaction(function () use ($actor, $tenantId, $input, $policy, $status, $observationHash): array {
            $existing = DB::table('operations_queue_health_snapshots')
                ->where('tenant_id', $tenantId)
                ->where('observation_key_hash', $observationHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->source_checksum !== $input['source_checksum']) {
                    throw ValidationException::withMessages([
                        'observation_key' => 'Queue observation was replayed with different evidence.',
                    ]);
                }

                return ['snapshot' => $existing, 'replayed' => true];
            }

            $id = (string) Str::uuid7();
            DB::table('operations_queue_health_snapshots')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'observation_key_hash' => $observationHash,
                'queue_key' => $input['queue_key'],
                'queue_depth' => $input['queue_depth'],
                'oldest_age_seconds' => $input['oldest_age_seconds'],
                'failed_count' => $input['failed_count'],
                'dead_letter_count' => $input['dead_letter_count'],
                'depth_threshold' => $policy['depth'],
                'age_threshold_seconds' => $policy['oldest_age_seconds'],
                'status' => $status,
                'worker_set_checksum' => $input['worker_set_checksum'],
                'source_checksum' => $input['source_checksum'],
                'observed_at' => $input['observed_at'],
                'created_at' => now(),
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.operations.queue-health.recorded',
                'aggregate_type' => 'operations_queue_health_snapshot',
                'aggregate_id' => $id,
                'after' => [
                    'queue_key' => $input['queue_key'],
                    'status' => $status,
                    'source_checksum' => $input['source_checksum'],
                ],
                'occurred_at' => now(),
            ]);

            return [
                'snapshot' => DB::table('operations_queue_health_snapshots')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
