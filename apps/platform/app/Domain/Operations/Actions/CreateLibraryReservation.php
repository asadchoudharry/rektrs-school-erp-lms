<?php

namespace App\Domain\Operations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Operations\Models\LibraryItem;
use App\Domain\Operations\Models\LibraryReservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class CreateLibraryReservation
{
    /** @param array<string, mixed> $input
     * @return array{reservation:LibraryReservation,replayed:bool}
     */
    public function handle(User $actor, LibraryItem $item, array $input): array
    {
        Gate::forUser($actor)->authorize('operations.library.reservations.create');

        return DB::transaction(function () use ($actor, $input, $item): array {
            $locked = LibraryItem::query()->lockForUpdate()->findOrFail($item->getKey());
            $existing = LibraryReservation::query()
                ->where('reservation_key', $input['reservation_key'])
                ->lockForUpdate()
                ->first();
            if ($existing) {
                return ['reservation' => $existing, 'replayed' => true];
            }
            if ($locked->status === 'withdrawn') {
                throw ValidationException::withMessages(['item' => 'A withdrawn item cannot be reserved.']);
            }
            $position = LibraryReservation::query()
                ->where('library_item_id', $locked->getKey())
                ->whereIn('status', ['queued', 'ready'])
                ->lockForUpdate()
                ->count() + 1;
            $reservation = LibraryReservation::query()->create([
                'library_item_id' => $locked->getKey(),
                'borrower_type' => $input['borrower_type'],
                'borrower_id' => $input['borrower_id'],
                'reservation_key' => $input['reservation_key'],
                'queue_position' => $position,
                'status' => $locked->status === 'available' && $position === 1 ? 'ready' : 'queued',
                'reserved_at' => now(),
                'ready_until' => $locked->status === 'available' && $position === 1 ? now()->addDays(2) : null,
            ]);
            AuditEvent::query()->create([
                'tenant_id' => app(TenantContext::class)->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'operations.library.reservation_created',
                'aggregate_type' => 'library_reservation',
                'aggregate_id' => $reservation->getKey(),
                'after' => ['status' => $reservation->status, 'queue_position' => $position],
                'metadata' => ['reservation_key_hash' => hash('sha256', $input['reservation_key'])],
                'occurred_at' => now(),
            ]);

            return ['reservation' => $reservation, 'replayed' => false];
        }, attempts: 3);
    }
}
