<?php

namespace App\Domain\Operations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Operations\Models\TransportAssignment;
use App\Domain\Operations\Models\TransportBoardingEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RecordTransportBoardingEvent
{
    /** @param array<string, mixed> $input
     * @return array{event:TransportBoardingEvent,replayed:bool}
     */
    public function handle(User $actor, TransportAssignment $assignment, array $input): array
    {
        Gate::forUser($actor)->authorize('operations.transport.events.record');
        $tenantId = app(TenantContext::class)->tenantId();
        $key = trim((string) $input['event_key']);
        $requestChecksum = $this->requestChecksum([
            'tenant_id' => $tenantId,
            'transport_assignment_id' => (string) $assignment->getKey(),
            'actor_id' => (string) $actor->getKey(),
            'input' => $input,
        ]);

        return DB::transaction(function () use ($actor, $assignment, $input, $key, $requestChecksum, $tenantId): array {
            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                ["operations-transport-event:{$tenantId}:{$key}"],
            );

            $existing = TransportBoardingEvent::query()
                ->where('event_key', $key)
                ->lockForUpdate()
                ->first();
            if ($existing !== null) {
                if ($this->receiptMatches(
                    tenantId: $tenantId,
                    aggregateId: (string) $existing->getKey(),
                    actorId: (string) $actor->getKey(),
                    requestChecksum: $requestChecksum,
                )) {
                    return ['event' => $existing, 'replayed' => true];
                }

                throw ValidationException::withMessages([
                    'event_key' => 'Transport event replay does not match the original assignment, actor or provider evidence.',
                ]);
            }

            $locked = TransportAssignment::query()->lockForUpdate()->findOrFail($assignment->getKey());
            if ($locked->status !== 'active') {
                throw ValidationException::withMessages(['assignment' => 'Transport events require an active rider assignment.']);
            }

            $event = TransportBoardingEvent::query()->create([
                'transport_assignment_id' => $locked->getKey(),
                'event_key' => $key,
                'event_type' => $input['event_type'],
                'source' => $input['source'],
                'stop_code' => $input['stop_code'],
                'device_reference_hash' => $input['device_reference_hash'],
                'payload_checksum' => $input['payload_checksum'],
                'occurred_at' => $input['occurred_at'],
                'review_status' => 'accepted',
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => "operations.transport.{$event->event_type}",
                'aggregate_type' => 'transport_boarding_event',
                'aggregate_id' => $event->getKey(),
                'after' => [
                    'assignment_id' => $locked->getKey(),
                    'event_type' => $event->event_type,
                    'stop_code' => $event->stop_code,
                    'occurred_at' => $event->occurred_at,
                ],
                'metadata' => [
                    'event_key_hash' => hash('sha256', $key),
                    'request_checksum' => $requestChecksum,
                ],
                'occurred_at' => now(),
            ]);

            return ['event' => $event, 'replayed' => false];
        }, attempts: 3);
    }

    private function receiptMatches(
        string $tenantId,
        string $aggregateId,
        string $actorId,
        string $requestChecksum,
    ): bool {
        $receipt = AuditEvent::query()
            ->where('tenant_id', $tenantId)
            ->where('aggregate_type', 'transport_boarding_event')
            ->where('aggregate_id', $aggregateId)
            ->where('actor_id', $actorId)
            ->orderByDesc('occurred_at')
            ->first();
        $metadata = $receipt?->getAttribute('metadata');
        $recorded = is_array($metadata) ? ($metadata['request_checksum'] ?? null) : null;

        return is_string($recorded) && hash_equals($recorded, $requestChecksum);
    }

    /** @param array<string, mixed> $payload */
    private function requestChecksum(array $payload): string
    {
        return hash('sha256', json_encode($this->canonicalize($payload), JSON_THROW_ON_ERROR));
    }

    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->canonicalize($item), $value);
        }

        ksort($value, SORT_STRING);
        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalize($item);
        }

        return $value;
    }
}
