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

        return DB::transaction(function () use ($actor, $assignment, $input): array {
            $existing = TransportBoardingEvent::query()
                ->where('event_key', $input['event_key'])
                ->lockForUpdate()
                ->first();
            if ($existing) {
                return ['event' => $existing, 'replayed' => true];
            }

            $locked = TransportAssignment::query()->lockForUpdate()->findOrFail($assignment->getKey());
            if ($locked->status !== 'active') {
                throw ValidationException::withMessages(['assignment' => 'Transport events require an active rider assignment.']);
            }

            $event = TransportBoardingEvent::query()->create([
                'transport_assignment_id' => $locked->getKey(),
                'event_key' => $input['event_key'],
                'event_type' => $input['event_type'],
                'source' => $input['source'],
                'stop_code' => $input['stop_code'],
                'device_reference_hash' => $input['device_reference_hash'],
                'payload_checksum' => $input['payload_checksum'],
                'occurred_at' => $input['occurred_at'],
                'review_status' => 'accepted',
            ]);

            AuditEvent::query()->create([
                'tenant_id' => app(TenantContext::class)->tenantId(),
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
                'metadata' => ['event_key_hash' => hash('sha256', $input['event_key'])],
                'occurred_at' => now(),
            ]);

            return ['event' => $event, 'replayed' => false];
        }, attempts: 3);
    }
}
