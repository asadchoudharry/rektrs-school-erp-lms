<?php

namespace App\Domain\AcademicOperations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\AcademicOperations\Models\TimetableEntry;
use App\Domain\AcademicOperations\Support\ExamAssessmentScope;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CreateTimetableEntry
{
    /**
     * @param  array<string, mixed>  $input
     * @return array{entry:TimetableEntry,conflicts:list<array<string,mixed>>,replayed:bool}
     */
    public function handle(User $actor, array $input, string $idempotencyKey): array
    {
        Gate::forUser($actor)->authorize('timetable.entries.manage');

        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);
        $campusId = $context->campusId()
            ?? throw ValidationException::withMessages(['context' => 'Campus context is required.']);
        $academicSessionId = $context->academicSessionId()
            ?? throw ValidationException::withMessages(['context' => 'Academic session context is required.']);
        $scope = "timetable.entry.create.{$context->tenantId()}";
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
            $this->advisoryLock("timetable-entry:{$scope}:{$keyHash}");

            $existingKey = DB::table('idempotency_keys')
                ->where('scope', $scope)
                ->where('key_hash', $keyHash)
                ->lockForUpdate()
                ->first();

            if ($existingKey !== null) {
                if ($existingKey->resource_type !== 'timetable_entry' || ! is_string($existingKey->resource_id)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'Timetable replay key has no verifiable completed resource.',
                    ]);
                }

                $receipt = AuditEvent::query()
                    ->where('tenant_id', $context->tenantId())
                    ->whereIn('action', ['timetable.entry.scheduled', 'timetable.entry.conflict_detected'])
                    ->where('aggregate_type', 'timetable_entry')
                    ->where('aggregate_id', $existingKey->resource_id)
                    ->where('actor_id', $actor->getKey())
                    ->orderByDesc('occurred_at')
                    ->first();
                $recordedMetadata = $receipt?->getAttribute('metadata');
                $recordedAfter = $receipt?->getAttribute('after');
                $recordedChecksum = is_array($recordedMetadata)
                    ? ($recordedMetadata['request_checksum'] ?? null)
                    : null;

                if (! is_string($recordedChecksum) || ! hash_equals($recordedChecksum, $requestChecksum)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'Timetable replay does not match the original request evidence or actor.',
                    ]);
                }

                $recordedConflicts = is_array($recordedAfter) && is_array($recordedAfter['conflicts'] ?? null)
                    ? array_values($recordedAfter['conflicts'])
                    : [];

                return [
                    'entry' => TimetableEntry::query()->findOrFail($existingKey->resource_id),
                    'conflicts' => $recordedConflicts,
                    'replayed' => true,
                ];
            }

            $this->advisoryLock(
                "timetable-schedule:{$context->tenantId()}:{$campusId}:{$input['weekday']}",
            );

            $assessmentScope = app(ExamAssessmentScope::class);
            if ($assessmentScope->sections()->where('academic_sections.id', $input['academic_section_id'])->lockForUpdate()->first() === null) {
                throw ValidationException::withMessages(['academic_section_id' => 'Select a section in the timetable scope.']);
            }

            if (! empty($input['subject_offering_id']) && $assessmentScope->offerings()
                ->where('subject_offerings.id', $input['subject_offering_id'])
                ->where('subject_offerings.academic_section_id', $input['academic_section_id'])
                ->lockForUpdate()->first() === null) {
                throw ValidationException::withMessages(['subject_offering_id' => 'Select an offering in the timetable session and section.']);
            }

            $overlapping = TimetableEntry::query()
                ->where('campus_id', $campusId)
                ->where('academic_session_id', $academicSessionId)
                ->where('weekday', $input['weekday'])
                ->where('status', '!=', 'cancelled')
                ->where('starts_at', '<', $input['ends_at'])
                ->where('ends_at', '>', $input['starts_at'])
                ->where(function ($query) use ($input): void {
                    $query->where('academic_section_id', $input['academic_section_id']);

                    if (! empty($input['teacher_membership_id'])) {
                        $query->orWhere('teacher_membership_id', $input['teacher_membership_id']);
                    }

                    if (! empty($input['room_code'])) {
                        $query->orWhere('room_code', $input['room_code']);
                    }
                })
                ->lockForUpdate()
                ->get();

            $conflicts = $overlapping
                ->map(fn (TimetableEntry $entry): array => [
                    'entry_id' => $entry->getKey(),
                    'section_conflict' => $entry->academic_section_id === $input['academic_section_id'],
                    'teacher_conflict' => $entry->teacher_membership_id === ($input['teacher_membership_id'] ?? null),
                    'room_conflict' => $entry->room_code !== null
                        && $entry->room_code === ($input['room_code'] ?? null),
                ])
                ->values()
                ->all();

            $entry = TimetableEntry::query()->create([
                'institution_id' => $institutionId,
                'campus_id' => $campusId,
                'academic_session_id' => $academicSessionId,
                'academic_section_id' => $input['academic_section_id'],
                'subject_offering_id' => $input['subject_offering_id'] ?? null,
                'teacher_membership_id' => $input['teacher_membership_id'] ?? null,
                'room_code' => $input['room_code'] ?? null,
                'weekday' => $input['weekday'],
                'starts_at' => $input['starts_at'],
                'ends_at' => $input['ends_at'],
                'status' => $conflicts === [] ? 'scheduled' : 'conflict',
                'version' => 1,
                'notes' => $input['notes'] ?? null,
                'created_by' => $actor->getKey(),
            ]);

            foreach ($conflicts as $conflict) {
                foreach (['section', 'teacher', 'room'] as $resource) {
                    if (! $conflict["{$resource}_conflict"]) {
                        continue;
                    }

                    DB::table('timetable_conflicts')->insert([
                        'id' => (string) Str::uuid7(),
                        'tenant_id' => $context->tenantId(),
                        'timetable_entry_id' => $entry->getKey(),
                        'conflicting_entry_id' => $conflict['entry_id'],
                        'conflict_type' => "{$resource}_overlap",
                        'severity' => 'blocking',
                        'status' => 'open',
                        'details' => json_encode([
                            'weekday' => $input['weekday'],
                            'starts_at' => $input['starts_at'],
                            'ends_at' => $input['ends_at'],
                        ], JSON_THROW_ON_ERROR),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => $conflicts === []
                    ? 'timetable.entry.scheduled'
                    : 'timetable.entry.conflict_detected',
                'aggregate_type' => 'timetable_entry',
                'aggregate_id' => $entry->getKey(),
                'after' => [
                    'status' => $entry->status,
                    'conflict_count' => count($conflicts),
                    'conflicts' => $conflicts,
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
                'resource_type' => 'timetable_entry',
                'resource_id' => $entry->getKey(),
                'created_at' => now(),
                'expires_at' => now()->addDay(),
            ]);

            return ['entry' => $entry, 'conflicts' => $conflicts, 'replayed' => false];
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
