<?php

namespace App\Domain\Operations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Operations\Models\HostelAllocation;
use App\Domain\Operations\Models\HostelRoom;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class AllocateHostelBed
{
    /** @param array<string, mixed> $input
     * @return array{allocation:HostelAllocation,replayed:bool}
     */
    public function handle(User $actor, HostelRoom $room, array $input): array
    {
        Gate::forUser($actor)->authorize('operations.hostel.allocate');

        return DB::transaction(function () use ($actor, $input, $room): array {
            $existing = HostelAllocation::query()
                ->where('allocation_key', $input['allocation_key'])
                ->lockForUpdate()
                ->first();
            if ($existing) {
                return ['allocation' => $existing, 'replayed' => true];
            }

            $lockedRoom = HostelRoom::query()->lockForUpdate()->findOrFail($room->getKey());
            $activeCount = HostelAllocation::query()
                ->where('hostel_room_id', $lockedRoom->getKey())
                ->whereIn('status', ['approved', 'checked_in'])
                ->whereNull('check_out_at')
                ->lockForUpdate()
                ->count();
            $studentHasAllocation = HostelAllocation::query()
                ->where('student_id', $input['student_id'])
                ->whereIn('status', ['approved', 'checked_in'])
                ->whereNull('check_out_at')
                ->exists();
            $bedOccupied = HostelAllocation::query()
                ->where('hostel_room_id', $lockedRoom->getKey())
                ->where('bed_code', $input['bed_code'])
                ->whereIn('status', ['approved', 'checked_in'])
                ->whereNull('check_out_at')
                ->exists();

            if ($activeCount >= $lockedRoom->capacity || $bedOccupied || $studentHasAllocation) {
                throw ValidationException::withMessages([
                    'allocation' => 'Room capacity, bed identity and resident overlap must all be clear.',
                ]);
            }

            $allocation = HostelAllocation::query()->create([
                'hostel_room_id' => $lockedRoom->getKey(),
                'student_id' => $input['student_id'],
                'allocation_key' => $input['allocation_key'],
                'bed_code' => $input['bed_code'],
                'guardian_evidence_hash' => $input['guardian_evidence_hash'],
                'check_in_at' => $input['check_in_at'],
                'status' => 'approved',
                'approved_by' => $actor->getKey(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => app(TenantContext::class)->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'operations.hostel.bed_allocated',
                'aggregate_type' => 'hostel_allocation',
                'aggregate_id' => $allocation->getKey(),
                'after' => [
                    'room_id' => $lockedRoom->getKey(),
                    'student_id' => $allocation->student_id,
                    'bed_code' => $allocation->bed_code,
                    'status' => 'approved',
                ],
                'metadata' => ['allocation_key_hash' => hash('sha256', $input['allocation_key'])],
                'occurred_at' => now(),
            ]);

            return ['allocation' => $allocation, 'replayed' => false];
        }, attempts: 3);
    }
}
