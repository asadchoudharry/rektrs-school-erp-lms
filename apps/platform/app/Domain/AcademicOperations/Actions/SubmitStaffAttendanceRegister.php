<?php

namespace App\Domain\AcademicOperations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\AcademicOperations\Models\StaffAttendanceEntry;
use App\Domain\AcademicOperations\Models\StaffAttendanceRegister;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Identity\Models\TenantMembership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SubmitStaffAttendanceRegister
{
    /** @param array<string, mixed> $input */
    public function handle(User $actor, array $input, string $idempotencyKey): StaffAttendanceRegister
    {
        Gate::forUser($actor)->authorize('staff_attendance.registers.submit');

        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);
        $campusId = $context->campusId()
            ?? throw ValidationException::withMessages(['context' => 'Campus context is required.']);

        return DB::transaction(function () use (
            $actor,
            $campusId,
            $context,
            $idempotencyKey,
            $input,
            $institutionId,
        ): StaffAttendanceRegister {
            $scope = "staff.attendance.register.submit.{$context->tenantId()}";
            $keyHash = hash('sha256', $idempotencyKey);
            $existingKey = DB::table('idempotency_keys')
                ->where('scope', $scope)
                ->where('key_hash', $keyHash)
                ->lockForUpdate()
                ->first();
            if ($existingKey?->resource_id) {
                return StaffAttendanceRegister::query()
                    ->with('entries')
                    ->findOrFail($existingKey->resource_id);
            }

            $membershipIds = collect($input['entries'])
                ->pluck('tenant_membership_id')
                ->unique()
                ->values();
            $eligibleMemberships = TenantMembership::query()
                ->whereIn('id', $membershipIds)
                ->where('status', 'active')
                ->lockForUpdate()
                ->get(['id']);
            $eligibleCount = $eligibleMemberships->count();
            if ($eligibleCount !== $membershipIds->count()) {
                throw ValidationException::withMessages([
                    'entries' => 'Every staff member must have an active tenant membership.',
                ]);
            }

            $counts = collect($input['entries'])->countBy('status');
            $register = StaffAttendanceRegister::query()->create([
                'institution_id' => $institutionId,
                'campus_id' => $campusId,
                'attendance_on' => $input['attendance_on'],
                'scope' => $input['scope'] ?? 'daily',
                'status' => 'submitted',
                'present_count' => ($counts['present'] ?? 0) + ($counts['remote'] ?? 0),
                'absent_count' => $counts['absent'] ?? 0,
                'late_count' => $counts['late'] ?? 0,
                'leave_count' => ($counts['leave'] ?? 0) + ($counts['excused'] ?? 0),
                'submitted_by' => $actor->getKey(),
                'submitted_at' => now(),
            ]);

            foreach ($input['entries'] as $entry) {
                StaffAttendanceEntry::query()->create([
                    'staff_attendance_register_id' => $register->getKey(),
                    'tenant_membership_id' => $entry['tenant_membership_id'],
                    'status' => $entry['status'],
                    'source' => $entry['source'] ?? 'manual',
                    'source_event_id' => $entry['source_event_id'] ?? null,
                    'late_minutes' => $entry['late_minutes'] ?? 0,
                    'worked_minutes' => $entry['worked_minutes'] ?? null,
                    'reason' => $entry['reason'] ?? null,
                    'recorded_at' => $entry['recorded_at'] ?? now(),
                    'recorded_by' => $actor->getKey(),
                ]);
            }

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'staff_attendance.register.submitted',
                'aggregate_type' => 'staff_attendance_register',
                'aggregate_id' => $register->getKey(),
                'after' => [
                    'staff_count' => count($input['entries']),
                    'attendance_on' => $input['attendance_on'],
                    'status_counts' => $counts->all(),
                ],
                'metadata' => ['idempotency_key_hash' => $keyHash],
                'occurred_at' => now(),
            ]);

            DB::table('idempotency_keys')->insert([
                'id' => (string) Str::uuid7(),
                'scope' => $scope,
                'key_hash' => $keyHash,
                'resource_type' => 'staff_attendance_register',
                'resource_id' => $register->getKey(),
                'created_at' => now(),
                'expires_at' => now()->addDay(),
            ]);

            return $register->load('entries');
        }, attempts: 3);
    }
}
