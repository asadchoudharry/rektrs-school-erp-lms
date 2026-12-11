<?php

namespace App\Domain\AcademicOperations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\AcademicOperations\Models\AssessmentResult;
use App\Domain\AcademicOperations\Models\Exam;
use App\Domain\AcademicOperations\Models\ResultPublication;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class TransitionExamResults
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function handle(User $actor, Exam $exam, string $transition, array $input = []): Exam
    {
        $permission = match ($transition) {
            'lock' => 'exams.marks.lock',
            'approve' => 'exams.results.approve',
            'publish' => 'exams.results.publish',
            default => throw ValidationException::withMessages(['transition' => 'Unsupported result transition.']),
        };
        Gate::forUser($actor)->authorize($permission);

        return DB::transaction(function () use ($actor, $exam, $input, $transition): Exam {
            $exam = Exam::query()->lockForUpdate()->findOrFail($exam->getKey());

            if ($transition === 'lock') {
                if ($exam->status === 'moderation'
                    && (string) $exam->marks_locked_by === (string) $actor->getKey()) {
                    return $exam->refresh();
                }

                if ($exam->status !== 'marks_entry') {
                    throw ValidationException::withMessages([
                        'exam' => 'Only an exam in marks entry may be locked for moderation.',
                    ]);
                }

                $this->ensureNoIncompleteResults($exam);
                $exam->update([
                    'status' => 'moderation',
                    'marks_locked_by' => $actor->getKey(),
                    'marks_locked_at' => now(),
                ]);
            }

            if ($transition === 'approve') {
                if ($exam->status === 'approved'
                    && (string) $exam->approved_by === (string) $actor->getKey()) {
                    return $exam->refresh();
                }

                if ($exam->status !== 'moderation' || $exam->marks_locked_by === null) {
                    throw ValidationException::withMessages(['exam' => 'Marks must be locked before approval.']);
                }
                if ((string) $exam->marks_locked_by === (string) $actor->getKey()) {
                    throw ValidationException::withMessages([
                        'actor' => 'Maker-checker control requires a different result approver.',
                    ]);
                }

                $this->ensureNoIncompleteResults($exam);
                $exam->update([
                    'status' => 'approved',
                    'approved_by' => $actor->getKey(),
                    'approved_at' => now(),
                ]);
            }

            if ($transition === 'publish') {
                if ($exam->status !== 'approved') {
                    throw ValidationException::withMessages(['exam' => 'Only approved results may be published.']);
                }

                ResultPublication::query()->updateOrCreate(
                    [
                        'exam_id' => $exam->getKey(),
                        'audience' => $input['audience'] ?? 'students_and_guardians',
                    ],
                    [
                        'status' => empty($input['scheduled_for']) ? 'published' : 'scheduled',
                        'scheduled_for' => $input['scheduled_for'] ?? null,
                        'published_at' => empty($input['scheduled_for']) ? now() : null,
                        'created_by' => $actor->getKey(),
                        'delivery_channels' => $input['delivery_channels'] ?? ['portal'],
                    ],
                );

                $exam->update([
                    'status' => empty($input['scheduled_for']) ? 'published' : 'publication_scheduled',
                    'published_by' => empty($input['scheduled_for']) ? $actor->getKey() : null,
                    'published_at' => empty($input['scheduled_for']) ? now() : null,
                ]);
            }

            $auditAction = match ($transition) {
                'lock' => 'exam.results.locked',
                'approve' => 'exam.results.approved',
                'publish' => 'exam.results.published',
            };

            AuditEvent::query()->create([
                'tenant_id' => app(TenantContext::class)->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => $auditAction,
                'aggregate_type' => 'exam',
                'aggregate_id' => $exam->getKey(),
                'after' => ['status' => $exam->status],
                'metadata' => ['maker_checker_enforced' => true],
                'occurred_at' => now(),
            ]);

            return $exam->refresh();
        }, attempts: 3);
    }

    private function ensureNoIncompleteResults(Exam $exam): void
    {
        $incomplete = AssessmentResult::query()
            ->whereIn('exam_assessment_id', $exam->assessments()->select('id'))
            ->where(function ($query): void {
                $query->where('status', 'draft')
                    ->orWhere(function ($query): void {
                        $query->where('attendance_status', '!=', 'absent')
                            ->whereNull('marks_scaled');
                    });
            })
            ->exists();

        if ($incomplete) {
            throw ValidationException::withMessages([
                'results' => 'Incomplete or draft results block this transition.',
            ]);
        }
    }
}
