<?php

namespace App\Domain\Learning\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Learning\Models\LmsCourse;
use App\Domain\Learning\Models\LmsCourseSection;
use App\Domain\Learning\Models\LmsLearningItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class CreateLmsCourse
{
    /** @param array<string, mixed> $input */
    public function handle(User $actor, array $input): LmsCourse
    {
        Gate::forUser($actor)->authorize('lms.courses.create');
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);
        $sessionId = $context->academicSessionId()
            ?? throw ValidationException::withMessages(['context' => 'Academic-session context is required.']);

        return DB::transaction(function () use ($actor, $context, $input, $institutionId, $sessionId): LmsCourse {
            $canonical = json_encode(
                ['sections' => $input['sections'], 'completion_policy' => $input['completion_policy'] ?? []],
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
            );
            $course = LmsCourse::query()->create([
                'institution_id' => $institutionId,
                'campus_id' => $context->campusId(),
                'academic_session_id' => $sessionId,
                'subject_offering_id' => $input['subject_offering_id'] ?? null,
                'code' => $input['code'],
                'title' => $input['title'],
                'summary' => $input['summary'] ?? null,
                'version' => $input['version'] ?? 1,
                'status' => 'draft',
                'content_checksum' => hash('sha256', $canonical),
                'completion_policy' => $input['completion_policy'] ?? [],
                'standards' => $input['standards'] ?? [],
                'created_by' => $actor->getKey(),
            ]);

            foreach ($input['sections'] as $sectionIndex => $sectionInput) {
                $section = LmsCourseSection::query()->create([
                    'lms_course_id' => $course->getKey(),
                    'title' => $sectionInput['title'],
                    'position' => $sectionIndex + 1,
                    'release_at' => $sectionInput['release_at'] ?? null,
                ]);
                foreach ($sectionInput['items'] as $itemIndex => $itemInput) {
                    LmsLearningItem::query()->create([
                        'lms_course_section_id' => $section->getKey(),
                        'kind' => $itemInput['kind'],
                        'title' => $itemInput['title'],
                        'position' => $itemIndex + 1,
                        'content_reference' => $itemInput['content_reference'] ?? null,
                        'content_checksum' => $itemInput['content_checksum'] ?? null,
                        'retention_class' => $itemInput['retention_class'] ?? 'course_content',
                        'required' => $itemInput['required'] ?? true,
                        'release_at' => $itemInput['release_at'] ?? null,
                        'metadata' => $itemInput['metadata'] ?? [],
                    ]);
                }
            }

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'lms.course.created',
                'aggregate_type' => 'lms_course',
                'aggregate_id' => $course->getKey(),
                'after' => [
                    'code' => $course->code,
                    'version' => $course->version,
                    'status' => 'draft',
                    'content_checksum' => $course->content_checksum,
                ],
                'metadata' => ['section_count' => count($input['sections'])],
                'occurred_at' => now(),
            ]);

            return $course;
        }, attempts: 3);
    }
}
