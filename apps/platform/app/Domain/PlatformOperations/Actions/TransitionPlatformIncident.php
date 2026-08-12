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

final class TransitionPlatformIncident
{
    private const TRANSITIONS = [
        'acknowledge' => ['from' => 'open', 'to' => 'investigating'],
        'mitigate' => ['from' => 'investigating', 'to' => 'monitoring'],
        'resolve' => ['from' => 'monitoring', 'to' => 'resolved'],
    ];

    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array{incident:object,replayed:bool} */
    public function handle(User $actor, string $incidentId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.operations.incidents.manage');
        $tenantId = $this->tenantContext->tenantId();
        $eventKeyHash = OperationsEvidence::referenceHash($input['event_key']);

        return DB::transaction(function () use ($actor, $tenantId, $incidentId, $input, $eventKeyHash): array {
            $incident = DB::table('operations_incidents')
                ->where('id', $incidentId)
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->first();
            abort_unless($incident, 404);

            $existing = DB::table('operations_incident_events')
                ->where('tenant_id', $tenantId)
                ->where('event_key_hash', $eventKeyHash)
                ->first();
            if ($existing) {
                if ($existing->evidence_checksum !== $input['evidence_checksum']) {
                    throw ValidationException::withMessages([
                        'event_key' => 'Incident event was replayed with different evidence.',
                    ]);
                }

                return ['incident' => $incident, 'replayed' => true];
            }

            $rule = self::TRANSITIONS[$input['transition']];
            if ($incident->status !== $rule['from']) {
                throw ValidationException::withMessages([
                    'transition' => "Incident must be {$rule['from']} before {$input['transition']}.",
                ]);
            }
            if ($input['transition'] === 'resolve' && empty($input['resolution_checksum'])) {
                throw ValidationException::withMessages([
                    'resolution_checksum' => 'Resolution evidence is required before an incident can resolve.',
                ]);
            }

            $actorHash = OperationsEvidence::actorHash($actor);
            $updates = ['status' => $rule['to'], 'updated_at' => now()];
            if ($input['transition'] === 'acknowledge') {
                $updates['incident_commander_hash'] = $actorHash;
                $updates['acknowledged_at'] = $input['occurred_at'];
            } elseif ($input['transition'] === 'mitigate') {
                $updates['mitigated_at'] = $input['occurred_at'];
            } else {
                $updates['resolved_at'] = $input['occurred_at'];
                $updates['postmortem_due_at'] = $input['postmortem_due_at'];
                $updates['resolution_checksum'] = $input['resolution_checksum'];
            }
            DB::table('operations_incidents')->where('id', $incidentId)->update($updates);
            DB::table('operations_incident_events')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'incident_id' => $incidentId,
                'event_key_hash' => $eventKeyHash,
                'transition' => $input['transition'],
                'from_status' => $rule['from'],
                'to_status' => $rule['to'],
                'actor_hash' => $actorHash,
                'evidence_checksum' => $input['evidence_checksum'],
                'occurred_at' => $input['occurred_at'],
                'created_at' => now(),
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => "platform.operations.incident.{$input['transition']}",
                'aggregate_type' => 'operations_incident',
                'aggregate_id' => $incidentId,
                'before' => ['status' => $rule['from']],
                'after' => ['status' => $rule['to'], 'evidence_checksum' => $input['evidence_checksum']],
                'occurred_at' => now(),
            ]);

            return [
                'incident' => DB::table('operations_incidents')->where('id', $incidentId)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
