<?php

namespace App\Domain\Learning\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Learning\Models\LmsGradebookEntry;
use App\Domain\Learning\Models\LmsSubmission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class GradeLmsSubmission
{
    /** @param array<string, mixed> $input */
    public function handle(User $actor, LmsSubmission $submission, array $input): LmsGradebookEntry
    {
        Gate::forUser($actor)->authorize('lms.gradebook.manage');
        $context = app(TenantContext::class);
        $score = (int) $input['score_basis_points'];
        if ($score < 0 || $score > 10000) {
            throw ValidationException::withMessages(['score_basis_points' => 'Score must be between 0 and 10000 basis points.']);
        }

        return DB::transaction(function () use ($actor, $context, $input, $score, $submission): LmsGradebookEntry {
            $locked = LmsSubmission::query()->lockForUpdate()->findOrFail($submission->getKey());
            $expectedVersion = (int) $input['grading_version'];
            $publish = (bool) ($input['publish'] ?? false);
            if ($expectedVersion !== (int) $locked->grading_version + 1) {
                throw ValidationException::withMessages(['grading_version' => 'Stale grading version. Reload before grading.']);
            }
            $locked->update([
                'status' => 'graded',
                'score_basis_points' => $score,
                'grading_version' => $expectedVersion,
                'graded_by' => $actor->getKey(),
                'graded_at' => now(),
            ]);

            $courseId = DB::table('lms_assignments')
                ->where('tenant_id', $context->tenantId())
                ->where('id', $locked->lms_assignment_id)
                ->value('lms_course_id');
            $entry = LmsGradebookEntry::query()->updateOrCreate(
                [
                    'student_id' => $locked->student_id,
                    'source_type' => 'assignment_submission',
                    'source_id' => $locked->getKey(),
                ],
                [
                    'institution_id' => $context->institutionId(),
                    'academic_session_id' => $context->academicSessionId(),
                    'lms_course_id' => $courseId,
                    'score_basis_points' => $score,
                    'grading_version' => $expectedVersion,
                    'status' => $publish ? 'published' : 'draft',
                    'recorded_by' => $actor->getKey(),
                    'published_at' => $publish ? now() : null,
                ],
            );

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'lms.gradebook.recorded',
                'aggregate_type' => 'lms_gradebook_entry',
                'aggregate_id' => $entry->getKey(),
                'after' => [
                    'score_basis_points' => $score,
                    'grading_version' => $expectedVersion,
                    'status' => $entry->status,
                ],
                'metadata' => ['source_type' => 'assignment_submission', 'source_id' => $locked->getKey()],
                'occurred_at' => now(),
            ]);

            return $entry;
        }, attempts: 3);
    }
}
