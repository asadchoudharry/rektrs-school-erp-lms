<?php

namespace App\Domain\AcademicOperations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\AcademicOperations\Models\AssessmentResult;
use App\Domain\AcademicOperations\Models\ExamAssessment;
use App\Domain\AcademicOperations\Models\GradeScale;
use App\Domain\AcademicOperations\Support\GradeCalculator;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Sis\Models\Enrollment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RecordAssessmentMarks
{
    public function __construct(private readonly GradeCalculator $calculator)
    {
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<AssessmentResult>
     */
    public function handle(User $actor, ExamAssessment $assessment, array $rows): array
    {
        Gate::forUser($actor)->authorize('exams.marks.enter');

        return DB::transaction(function () use ($actor, $assessment, $rows): array {
            $assessment = ExamAssessment::query()
                ->with('exam')
                ->lockForUpdate()
                ->findOrFail($assessment->getKey());

            if (! in_array($assessment->exam->status, ['marks_entry', 'moderation'], true)) {
                throw ValidationException::withMessages([
                    'exam' => 'Marks can only be entered during marks entry or moderation.',
                ]);
            }

            $scale = GradeScale::query()->findOrFail($assessment->exam->grade_scale_id);
            $results = [];

            foreach ($rows as $row) {
                Enrollment::query()
                    ->whereKey($row['enrollment_id'])
                    ->where('academic_section_id', $assessment->academic_section_id)
                    ->where('academic_session_id', $assessment->exam->academic_session_id)
                    ->firstOrFail();

                $calculated = $row['attendance_status'] === 'absent'
                    ? [
                        'marks_scaled' => null,
                        'percentage_basis_points' => null,
                        'grade_code' => null,
                        'grade_points_scaled' => null,
                    ]
                    : $this->calculator->calculate(
                        marks: $row['marks'],
                        maximumMarks: $this->scaledToDecimal($assessment->maximum_marks_scaled),
                        bands: $scale->bands,
                    );

                $result = AssessmentResult::query()
                    ->where('exam_assessment_id', $assessment->getKey())
                    ->where('enrollment_id', $row['enrollment_id'])
                    ->lockForUpdate()
                    ->first();

                $attributes = [
                    ...$calculated,
                    'attendance_status' => $row['attendance_status'],
                    'status' => 'entered',
                    'teacher_remark' => $row['teacher_remark'] ?? null,
                    'entered_by' => $actor->getKey(),
                    'entered_at' => now(),
                    'version' => ($result?->version ?? 0) + 1,
                ];

                if ($result === null) {
                    $result = AssessmentResult::query()->create([
                        'exam_assessment_id' => $assessment->getKey(),
                        'enrollment_id' => $row['enrollment_id'],
                        ...$attributes,
                    ]);
                } else {
                    $result->update($attributes);
                }

                $results[] = $result;
            }

            AuditEvent::query()->create([
                'tenant_id' => app(TenantContext::class)->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'exam.marks.recorded',
                'aggregate_type' => 'exam_assessment',
                'aggregate_id' => $assessment->getKey(),
                'after' => ['records_written' => count($results)],
                'metadata' => ['calculation_scale' => 100, 'percentage_scale' => 10000],
                'occurred_at' => now(),
            ]);

            return $results;
        }, attempts: 3);
    }

    private function scaledToDecimal(int $value): string
    {
        return sprintf('%d.%02d', intdiv($value, 100), $value % 100);
    }
}
