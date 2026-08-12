<?php

namespace App\Domain\Operations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Operations\Models\TransportLocationEvent;
use App\Domain\Operations\Models\TransportVehicle;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RecordTransportLocationEvent
{
    /** @param array<string, mixed> $input
     * @return array{event:TransportLocationEvent,replayed:bool}
     */
    public function handle(User $actor, TransportVehicle $vehicle, array $input): array
    {
        Gate::forUser($actor)->authorize('operations.transport.location.record');
        if ($vehicle->status !== 'active') {
            throw ValidationException::withMessages(['vehicle' => 'Location evidence requires an active vehicle.']);
        }

        return DB::transaction(function () use ($actor, $input, $vehicle): array {
            TransportVehicle::query()->lockForUpdate()->findOrFail($vehicle->getKey());
            $existing = TransportLocationEvent::query()
                ->where('event_key', $input['event_key'])
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if (! hash_equals((string) $existing->payload_checksum, (string) $input['payload_checksum'])) {
                    throw ValidationException::withMessages([
                        'event_key' => 'GPS event identity was replayed with different evidence.',
                    ]);
                }

                return ['event' => $existing, 'replayed' => true];
            }
            $event = TransportLocationEvent::query()->create([
                'transport_vehicle_id' => $vehicle->getKey(),
                'transport_route_id' => $input['transport_route_id'] ?? null,
                'event_key' => $input['event_key'],
                'provider' => $input['provider'],
                'device_reference_hash' => $input['device_reference_hash'],
                'position_geohash' => $input['position_geohash'],
                'precision_meters' => $input['precision_meters'],
                'speed_kph' => $input['speed_kph'] ?? null,
                'payload_checksum' => $input['payload_checksum'],
                'occurred_at' => $input['occurred_at'],
                'retention_expires_at' => $input['retention_expires_at'],
                'status' => 'accepted',
            ]);
            AuditEvent::query()->create([
                'tenant_id' => app(TenantContext::class)->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'operations.transport.location_recorded',
                'aggregate_type' => 'transport_location_event',
                'aggregate_id' => $event->getKey(),
                'after' => [
                    'provider' => $event->provider,
                    'precision_meters' => $event->precision_meters,
                    'retention_expires_at' => $event->retention_expires_at,
                ],
                'metadata' => ['payload_checksum' => $event->payload_checksum],
                'occurred_at' => now(),
            ]);

            return ['event' => $event, 'replayed' => false];
        }, attempts: 3);
    }
}
