<?php

namespace App\Domain\AcademicOperations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\AcademicOperations\Models\TimetableSubstitution;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class DecideTimetableSubstitution
{
    public function handle(
        User $actor,
        TimetableSubstitution $substitution,
        string $decision,
        ?string $reason,
    ): TimetableSubstitution {
        Gate::forUser($actor)->authorize('timetable.substitutions.approve');

        return DB::transaction(function () use ($actor, $decision, $reason, $substitution): TimetableSubstitution {
            $substitution = TimetableSubstitution::query()
                ->lockForUpdate()
                ->findOrFail($substitution->getKey());

            if ($substitution->status !== 'proposed') {
                throw ValidationException::withMessages([
                    'substitution' => 'Only a proposed substitution may be decided.',
                ]);
            }
            if ($substitution->requested_by === $actor->getKey()) {
                throw ValidationException::withMessages([
                    'actor' => 'Maker-checker control requires a different substitution approver.',
                ]);
            }

            $approved = $decision === 'approved';
            $substitution->update([
                'status' => $decision,
                'approved_by' => $approved ? $actor->getKey() : null,
                'approved_at' => $approved ? now() : null,
                'rejected_by' => $approved ? null : $actor->getKey(),
                'rejected_at' => $approved ? null : now(),
                'decision_reason' => $reason,
            ]);

            DB::table('academic_operation_outbox')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => app(TenantContext::class)->tenantId(),
                'event_type' => "timetable.substitution.{$decision}",
                'aggregate_type' => 'timetable_substitution',
                'aggregate_id' => $substitution->getKey(),
                'payload' => json_encode([
                    'occurs_on' => $substitution->occurs_on->toDateString(),
                    'original_teacher_membership_id' => $substitution->original_teacher_membership_id,
                    'replacement_teacher_membership_id' => $substitution->replacement_teacher_membership_id,
                    'decision_reason' => $reason,
                ], JSON_THROW_ON_ERROR),
                'status' => 'pending',
                'available_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => app(TenantContext::class)->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => "timetable.substitution.{$decision}",
                'aggregate_type' => 'timetable_substitution',
                'aggregate_id' => $substitution->getKey(),
                'after' => ['status' => $decision],
                'metadata' => [
                    'maker_checker_enforced' => true,
                    'notification_outbox_recorded' => true,
                ],
                'occurred_at' => now(),
            ]);

            return $substitution->refresh();
        }, attempts: 3);
    }
}
