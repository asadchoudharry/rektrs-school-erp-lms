<?php

namespace App\Domain\AcademicOperations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\AcademicOperations\Models\AttendanceCorrection;
use App\Domain\AcademicOperations\Models\AttendanceEntry;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RequestAttendanceCorrection
{
    public function handle(
        User $actor,
        AttendanceEntry $entry,
        string $toStatus,
        string $reason,
    ): AttendanceCorrection {
        Gate::forUser($actor)->authorize('attendance.corrections.request');

        if ($entry->status === $toStatus) {
            throw ValidationException::withMessages([
                'to_status' => 'The requested status must change the attendance entry.',
            ]);
        }

        return DB::transaction(function () use ($actor, $entry, $reason, $toStatus): AttendanceCorrection {
            $entry = AttendanceEntry::query()->lockForUpdate()->findOrFail($entry->getKey());

            $pending = AttendanceCorrection::query()
                ->where('attendance_entry_id', $entry->getKey())
                ->where('status', 'pending')
                ->exists();
            if ($pending) {
                throw ValidationException::withMessages([
                    'entry' => 'A pending correction already exists for this attendance entry.',
                ]);
            }

            $correction = AttendanceCorrection::query()->create([
                'attendance_entry_id' => $entry->getKey(),
                'from_status' => $entry->status,
                'to_status' => $toStatus,
                'reason' => $reason,
                'status' => 'pending',
                'requested_by' => $actor->getKey(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => app(TenantContext::class)->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'attendance.correction.requested',
                'aggregate_type' => 'attendance_correction',
                'aggregate_id' => $correction->getKey(),
                'before' => ['status' => $entry->status],
                'after' => ['status' => $toStatus],
                'metadata' => ['reason' => $reason],
                'occurred_at' => now(),
            ]);

            return $correction;
        }, attempts: 3);
    }
}
