<?php

namespace App\Domain\PlatformOperations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\PlatformOperations\Support\OperationsEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class OpenPlatformIncident
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array{incident:object,replayed:bool} */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.operations.incidents.manage');
        $tenantId = $this->tenantContext->tenantId();
        $incidentKeyHash = OperationsEvidence::referenceHash($input['incident_key']);
        $eventKeyHash = OperationsEvidence::referenceHash("{$input['incident_key']}:opened");
        $actorHash = OperationsEvidence::actorHash($actor);

        return DB::transaction(function () use (
            $actor,
            $tenantId,
            $input,
            $incidentKeyHash,
            $eventKeyHash,
            $actorHash,
        ): array {
            $existing = DB::table('operations_incidents')
                ->where('tenant_id', $tenantId)
                ->where('incident_key_hash', $incidentKeyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->symptom_checksum !== $input['symptom_checksum']) {
                    throw ValidationException::withMessages([
                        'incident_key' => 'Incident key was replayed with different symptom evidence.',
                    ]);
                }

                return ['incident' => $existing, 'replayed' => true];
            }

            $incidentId = (string) Str::uuid7();
            DB::table('operations_incidents')->insert([
                'id' => $incidentId,
                'tenant_id' => $tenantId,
                'incident_key_hash' => $incidentKeyHash,
                'severity' => $input['severity'],
                'summary_code' => $input['summary_code'],
                'affected_capability_keys' => json_encode(array_values(array_unique($input['affected_capability_keys']))),
                'status' => 'open',
                'opened_by_hash' => $actorHash,
                'symptom_checksum' => $input['symptom_checksum'],
                'started_at' => $input['started_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('operations_incident_events')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'incident_id' => $incidentId,
                'event_key_hash' => $eventKeyHash,
                'transition' => 'opened',
                'from_status' => 'none',
                'to_status' => 'open',
                'actor_hash' => $actorHash,
                'evidence_checksum' => $input['symptom_checksum'],
                'occurred_at' => $input['started_at'],
                'created_at' => now(),
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.operations.incident.opened',
                'aggregate_type' => 'operations_incident',
                'aggregate_id' => $incidentId,
                'after' => [
                    'severity' => $input['severity'],
                    'summary_code' => $input['summary_code'],
                    'symptom_checksum' => $input['symptom_checksum'],
                ],
                'occurred_at' => now(),
            ]);

            return [
                'incident' => DB::table('operations_incidents')->where('id', $incidentId)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
