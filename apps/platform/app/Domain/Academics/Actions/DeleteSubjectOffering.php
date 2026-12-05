<?php

namespace App\Domain\Academics\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Academics\Models\SubjectOffering;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class DeleteSubjectOffering
{
    public function handle(User $actor, string $id): void
    {
        Gate::forUser($actor)->authorize('academics.sessions.manage');
        $context = app(TenantContext::class);

        $linkedCourseIds = DB::transaction(function () use ($actor, $id, $context): array {
            $offering = SubjectOffering::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($offering->academic_session_id !== $context->academicSessionId()) {
                throw ValidationException::withMessages(['subject_offering_id' => 'Offering is outside the active academic session.']);
            }

            $linkedCourseIds = DB::table('lms_courses')
                ->where('subject_offering_id', $id)
                ->lockForUpdate()
                ->pluck('id')
                ->all();

            if ($linkedCourseIds !== []) {
                AuditEvent::query()->create([
                    'tenant_id' => $context->tenantId(),
                    'actor_id' => $actor->getKey(),
                    'action' => 'academics.subject_offering.delete_blocked_lms_courses',
                    'aggregate_type' => 'subject_offering',
                    'aggregate_id' => $id,
                    'before' => ['linked_lms_course_ids' => $linkedCourseIds],
                    'after' => ['offering_preserved' => true, 'lms_courses_preserved' => true],
                    'metadata' => ['reason' => 'linked_lms_courses'],
                    'occurred_at' => now(),
                ]);

                return $linkedCourseIds;
            }

            foreach (['exam_assessments', 'timetable_entries', 'attendance_registers'] as $table) {
                if (DB::table($table)->where('subject_offering_id', $id)->exists()) {
                    throw ValidationException::withMessages(['subject_offering_id' => 'Offering is in use and cannot be deleted.']);
                }
            }

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'academics.subject_offering.deleted',
                'aggregate_type' => 'subject_offering',
                'aggregate_id' => $id,
                'before' => ['subject_id' => $offering->subject_id, 'academic_section_id' => $offering->academic_section_id],
                'occurred_at' => now(),
            ]);
            $offering->delete();

            return [];
        }, attempts: 3);

        if ($linkedCourseIds !== []) {
            throw ValidationException::withMessages([
                'subject_offering_id' => 'Offering is linked to LMS courses and cannot be deleted.',
            ]);
        }
    }
}
