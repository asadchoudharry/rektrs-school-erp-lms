<?php

namespace App\Domain\AcademicOperations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\AcademicOperations\Models\AttendanceEntry;
use App\Domain\AcademicOperations\Models\AttendanceRegister;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Sis\Models\Enrollment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SubmitAttendanceRegister
{
    private const ALLOWED_STATUSES = [
        'present',
        'absent',
        'late',
        'excused',
        'leave',
        'remote',
    ];

    /**
     * @param  array<string, mixed>  $input
     * @return array{register:AttendanceRegister,replayed:bool}
     */
    public function handle(User $actor, array $input, string $idempotencyKey): array
    {
        Gate::forUser($actor)->authorize('attendance.registers.submit');

        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);
        $campusId = $context->campusId()
            ?? throw ValidationException::withMessages(['context' => 'Campus context is required.']);
        $academicSessionId = $context->academicSessionId()
            ?? throw ValidationException::withMessages(['context' => 'Academic session context is required.']);
        $scope = "attendance.register.submit.{$context->tenantId()}";
        $requestChecksum = $this->requestChecksum([
            'tenant_id' => $context->tenantId(),
            'institution_id' => $institutionId,
            'campus_id' => $campusId,
            'academic_session_id' => $academicSessionId,
            'actor_id' => (string) $actor->getKey(),
            'input' => $input,
        ]);

        return DB::transaction(function () use (
            $academicSessionId,
            $actor,
            $campusId,
            $context,
            $idempotencyKey,
            $input,
            $institutionId,
            $requestChecksum,
            $scope,
        ): array {
            $keyHash = hash('sha256', $idempotencyKey);
            $this->advisoryLock("attendance-register:{$scope}:{$keyHash}");

            $existingKey = DB::table('idempotency_keys')
                ->where('scope', $scope)
                ->where('key_hash', $keyHash)
                ->lockForUpdate()
                ->first();

            if ($existingKey !== null) {
                if ($existingKey->resource_type !== 'attendance_register' || ! is_string($existingKey->resource_id)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'Attendance replay key has no verifiable completed resource.',
                    ]);
                }

                $receipt = AuditEvent::query()
                    ->where('tenant_id', $context->tenantId())
                    ->where('action', 'attendance.register.submitted')
                    ->where('aggregate_type', 'attendance_register')
                    ->where('aggregate_id', $existingKey->resource_id)
                    ->where('actor_id', $actor->getKey())
                    ->orderByDesc('occurred_at')
                    ->first();
                $recordedMetadata = $receipt?->getAttribute('metadata');
                $recordedChecksum = is_array($recordedMetadata)
                    ? ($recordedMetadata['request_checksum'] ?? null)
                    : null;

                if (! is_string($recordedChecksum) || ! hash_equals($recordedChecksum, $requestChecksum)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'Attendance replay does not match the original request evidence or actor.',
                    ]);
                }

                return [
                    'register' => AttendanceRegister::query()
                        ->with('entries')
                        ->findOrFail($existingKey->resource_id),
                    'replayed' => true,
                ];
            }

            $enrollmentIds = collect($input['entries'])
                ->pluck('enrollment_id')
                ->unique()
                ->values();
            $eligibleEnrollmentIds = Enrollment::query()
                ->whereIn('id', $enrollmentIds)
                ->where('campus_id', $campusId)
                ->where('academic_session_id', $academicSessionId)
                ->where('academic_section_id', $input['academic_section_id'])
                ->where('status', 'active')
                ->lockForUpdate()
                ->pluck('id');

            if ($eligibleEnrollmentIds->count() !== $enrollmentIds->count()) {
                throw ValidationException::withMessages([
                    'entries' => 'Every learner must have an active enrollment in this campus, section and session.',
                ]);
            }

            $counts = array_fill_keys(self::ALLOWED_STATUSES, 0);
            foreach ($input['entries'] as $entry) {
                $counts[$entry['status']]++;
            }

            $register = AttendanceRegister::query()->create([
                'institution_id' => $institutionId,
                'campus_id' => $campusId,
                'academic_session_id' => $academicSessionId,
                'academic_section_id' => $input['academic_section_id'],
                'subject_offering_id' => $input['subject_offering_id'] ?? null,
                'timetable_entry_id' => $input['timetable_entry_id'] ?? null,
                'attendance_on' => $input['attendance_on'],
                'scope' => $input['scope'],
                'status' => 'submitted',
                'present_count' => $counts['present'] + $counts['remote'],
                'absent_count' => $counts['absent'],
                'late_count' => $counts['late'],
                'excused_count' => $counts['excused'] + $counts['leave'],
                'submitted_by' => $actor->getKey(),
                'submitted_at' => now(),
            ]);

            foreach ($input['entries'] as $entry) {
                AttendanceEntry::query()->create([
                    'attendance_register_id' => $register->getKey(),
                    'enrollment_id' => $entry['enrollment_id'],
                    'status' => $entry['status'],
                    'source' => $entry['source'] ?? 'manual',
                    'source_event_id' => $entry['source_event_id'] ?? null,
                    'late_minutes' => $entry['late_minutes'] ?? 0,
                    'reason' => $entry['reason'] ?? null,
                    'recorded_at' => $entry['recorded_at'] ?? now(),
                    'recorded_by' => $actor->getKey(),
                ]);
            }

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'attendance.register.submitted',
                'aggregate_type' => 'attendance_register',
                'aggregate_id' => $register->getKey(),
                'after' => [
                    'scope' => $register->scope,
                    'student_count' => count($input['entries']),
                    'present_count' => $register->present_count,
                    'absent_count' => $register->absent_count,
                    'late_count' => $register->late_count,
                    'excused_count' => $register->excused_count,
                ],
                'metadata' => [
                    'idempotency_key_hash' => $keyHash,
                    'request_checksum' => $requestChecksum,
                ],
                'occurred_at' => now(),
            ]);

            DB::table('idempotency_keys')->insert([
                'id' => (string) Str::uuid7(),
                'scope' => $scope,
                'key_hash' => $keyHash,
                'resource_type' => 'attendance_register',
                'resource_id' => $register->getKey(),
                'created_at' => now(),
                'expires_at' => now()->addDay(),
            ]);

            return ['register' => $register->load('entries'), 'replayed' => false];
        }, attempts: 3);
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

    private function advisoryLock(string $key): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$key]);
        }
    }
}
