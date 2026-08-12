<?php

namespace App\Domain\AcademicOperations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\AcademicOperations\Models\TimetableEntry;
use App\Domain\AcademicOperations\Models\TimetableSubstitution;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RequestTimetableSubstitution
{
    /** @param array<string, mixed> $input */
    public function handle(
        User $actor,
        TimetableEntry $entry,
        array $input,
    ): TimetableSubstitution {
        Gate::forUser($actor)->authorize('timetable.substitutions.request');

        return DB::transaction(function () use ($actor, $entry, $input): TimetableSubstitution {
            $entry = TimetableEntry::query()->lockForUpdate()->findOrFail($entry->getKey());
            $occursOn = Carbon::parse($input['occurs_on']);

            if ($entry->weekday !== $occursOn->dayOfWeekIso) {
                throw ValidationException::withMessages([
                    'occurs_on' => 'The substitution date must match the recurring timetable weekday.',
                ]);
            }

            $replacementId = $input['replacement_teacher_membership_id'];
            $conflicts = TimetableEntry::query()
                ->where('campus_id', $entry->campus_id)
                ->where('weekday', $entry->weekday)
                ->where('teacher_membership_id', $replacementId)
                ->where('status', '!=', 'cancelled')
                ->where('starts_at', '<', $entry->ends_at)
                ->where('ends_at', '>', $entry->starts_at)
                ->lockForUpdate()
                ->count();
            if ($conflicts > 0) {
                throw ValidationException::withMessages([
                    'replacement_teacher_membership_id' => 'The replacement teacher is not available for this period.',
                ]);
            }

            $dailyLoad = TimetableEntry::query()
                ->where('campus_id', $entry->campus_id)
                ->where('weekday', $entry->weekday)
                ->where('teacher_membership_id', $replacementId)
                ->where('status', 'scheduled')
                ->count();
            if ($dailyLoad >= 8) {
                throw ValidationException::withMessages([
                    'replacement_teacher_membership_id' => 'The replacement teacher has reached the configured daily workload limit.',
                ]);
            }

            $substitution = TimetableSubstitution::query()->create([
                'timetable_entry_id' => $entry->getKey(),
                'occurs_on' => $occursOn->toDateString(),
                'original_teacher_membership_id' => $entry->teacher_membership_id,
                'replacement_teacher_membership_id' => $replacementId,
                'status' => 'proposed',
                'reason' => $input['reason'],
                'requested_by' => $actor->getKey(),
                'availability_snapshot' => [
                    'overlap_count' => $conflicts,
                    'scheduled_periods' => $dailyLoad,
                    'checked_at' => now()->toIso8601String(),
                ],
            ]);

            AuditEvent::query()->create([
                'tenant_id' => app(TenantContext::class)->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'timetable.substitution.requested',
                'aggregate_type' => 'timetable_substitution',
                'aggregate_id' => $substitution->getKey(),
                'after' => [
                    'occurs_on' => $substitution->occurs_on->toDateString(),
                    'status' => $substitution->status,
                    'replacement_teacher_membership_id' => $replacementId,
                ],
                'metadata' => ['availability_checked' => true],
                'occurred_at' => now(),
            ]);

            return $substitution;
        }, attempts: 3);
    }
}
