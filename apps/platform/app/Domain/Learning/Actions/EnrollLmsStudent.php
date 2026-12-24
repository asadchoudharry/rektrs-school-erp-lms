<?php

namespace App\Domain\Learning\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Learning\Models\LmsCourse;
use App\Domain\Learning\Models\LmsEnrollment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class EnrollLmsStudent
{
    /**
     * @param  array<string, mixed>  $input
     * @return array{enrollment:LmsEnrollment,replayed:bool}
     */
    public function handle(User $actor, LmsCourse $course, array $input): array
    {
        Gate::forUser($actor)->authorize('lms.enrollments.manage');
        $context = app(TenantContext::class);
        if ($course->status !== 'published') {
            throw ValidationException::withMessages(['course' => 'Only a published course accepts enrollments.']);
        }

        return DB::transaction(function () use ($actor, $context, $course, $input): array {
            $key = trim((string) $input['enrollment_key']);
            $existing = LmsEnrollment::query()
                ->where('enrollment_key', $key)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                return ['enrollment' => $existing, 'replayed' => true];
            }

            $enrollment = LmsEnrollment::query()->create([
                'institution_id' => $context->institutionId(),
                'campus_id' => $context->campusId(),
                'academic_session_id' => $context->academicSessionId(),
                'lms_course_id' => $course->getKey(),
                'student_id' => $input['student_id'],
                'cohort_key' => $input['cohort_key'] ?? null,
                'enrollment_key' => $key,
                'status' => 'active',
                'progress_basis_points' => 0,
                'enrolled_by' => $actor->getKey(),
                'enrolled_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'lms.student.enrolled',
                'aggregate_type' => 'lms_enrollment',
                'aggregate_id' => $enrollment->getKey(),
                'after' => [
                    'course_id' => $course->getKey(),
                    'student_id' => $enrollment->student_id,
                    'status' => 'active',
                ],
                'metadata' => ['enrollment_key_hash' => hash('sha256', $key)],
                'occurred_at' => now(),
            ]);

            return ['enrollment' => $enrollment, 'replayed' => false];
        }, attempts: 3);
    }
}
