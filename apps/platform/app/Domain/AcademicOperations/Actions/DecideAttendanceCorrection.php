<?php

namespace App\Domain\AcademicOperations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\AcademicOperations\Models\AttendanceCorrection;
use App\Domain\AcademicOperations\Models\AttendanceEntry;
use App\Domain\AcademicOperations\Models\AttendanceRegister;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class DecideAttendanceCorrection
{
    public function handle(
        User $actor,
        AttendanceCorrection $correction,
        string $decision,
        ?string $decisionReason,
    ): AttendanceCorrection {
        Gate::forUser($actor)->authorize('attendance.corrections.approve');

        return DB::transaction(function () use ($actor, $correction, $decision, $decisionReason): AttendanceCorrection {
            $correction = AttendanceCorrection::query()
                ->lockForUpdate()
                ->findOrFail($correction->getKey());

            if ($correction->status !== 'pending') {
                throw ValidationException::withMessages([
                    'correction' => 'Only a pending correction may be decided.',
                ]);
            }
            if ($correction->requested_by === $actor->getKey()) {
                throw ValidationException::withMessages([
                    'actor' => 'Maker-checker control requires a different correction approver.',
                ]);
            }

            $entry = AttendanceEntry::query()
                ->lockForUpdate()
                ->findOrFail($correction->attendance_entry_id);

            if ($decision === 'approved') {
                if ($entry->status !== $correction->from_status) {
                    throw ValidationException::withMessages([
                        'entry' => 'The attendance entry changed after this correction was requested.',
                    ]);
                }
                $entry->update([
                    'status' => $correction->to_status,
                    'source' => 'approved_correction',
                    'reason' => $correction->reason,
                    'recorded_by' => $actor->getKey(),
                    'recorded_at' => now(),
                ]);
                $this->recalculateRegister($entry->attendance_register_id);
            }

            $correction->update([
                'status' => $decision,
                'approved_by' => $actor->getKey(),
                'approved_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => app(TenantContext::class)->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => "attendance.correction.{$decision}",
                'aggregate_type' => 'attendance_correction',
                'aggregate_id' => $correction->getKey(),
                'before' => ['status' => $correction->from_status],
                'after' => [
                    'status' => $decision === 'approved'
                        ? $correction->to_status
                        : $correction->from_status,
                ],
                'metadata' => [
                    'decision_reason' => $decisionReason,
                    'maker_checker_enforced' => true,
                ],
                'occurred_at' => now(),
            ]);

            return $correction->refresh();
        }, attempts: 3);
    }

    private function recalculateRegister(string $registerId): void
    {
        $counts = AttendanceEntry::query()
            ->where('attendance_register_id', $registerId)
            ->selectRaw(
                "count(*) filter (where status in ('present', 'remote')) as present_count, ".
                "count(*) filter (where status = 'absent') as absent_count, ".
                "count(*) filter (where status = 'late') as late_count, ".
                "count(*) filter (where status in ('excused', 'leave')) as excused_count",
            )
            ->firstOrFail();

        AttendanceRegister::query()->whereKey($registerId)->update([
            'present_count' => (int) $counts->present_count,
            'absent_count' => (int) $counts->absent_count,
            'late_count' => (int) $counts->late_count,
            'excused_count' => (int) $counts->excused_count,
        ]);
    }
}
