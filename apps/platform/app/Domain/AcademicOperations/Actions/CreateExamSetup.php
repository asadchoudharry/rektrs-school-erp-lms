<?php

namespace App\Domain\AcademicOperations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\AcademicOperations\Models\AssessmentExtension;
use App\Domain\AcademicOperations\Models\Exam;
use App\Domain\AcademicOperations\Models\ExamAssessment;
use App\Domain\AcademicOperations\Support\ExamAssessmentScope;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class CreateExamSetup
{
    /** @param  array<string, mixed>  $input */
    public function handle(User $actor, array $input): Exam
    {
        Gate::forUser($actor)->authorize('exams.setup.manage');

        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);
        $campusId = $context->campusId()
            ?? throw ValidationException::withMessages(['context' => 'Campus context is required.']);
        $sessionId = $context->academicSessionId()
            ?? throw ValidationException::withMessages(['context' => 'Academic session context is required.']);

        return DB::transaction(function () use (
            $actor,
            $campusId,
            $context,
            $input,
            $institutionId,
            $sessionId,
        ): Exam {
            $scope = app(ExamAssessmentScope::class);

            $seenOfferings = [];
            foreach ($input['assessments'] as $index => $assessmentInput) {
                $offeringId = strtolower($assessmentInput['subject_offering_id']);
                if (isset($seenOfferings[$offeringId])) {
                    throw ValidationException::withMessages([
                        "assessments.{$index}.subject_offering_id" => 'Each subject offering may appear only once per exam.',
                    ]);
                }
                $seenOfferings[$offeringId] = true;

                $maximum = $this->scaleMarks($assessmentInput['maximum_marks']);
                $pass = $this->scaleMarks($assessmentInput['pass_marks']);
                if ($maximum <= 0) {
                    throw ValidationException::withMessages([
                        "assessments.{$index}.maximum_marks" => 'Maximum marks must be greater than zero.',
                    ]);
                }
                if ($pass < 0 || $pass > $maximum) {
                    throw ValidationException::withMessages([
                        "assessments.{$index}.pass_marks" => 'Pass marks must be between zero and maximum marks.',
                    ]);
                }

                $section = $scope->sections()
                    ->where('academic_sections.id', $assessmentInput['academic_section_id'])
                    ->lockForUpdate()
                    ->first();

                if ($section === null) {
                    throw ValidationException::withMessages([
                        "assessments.{$index}.academic_section_id" => 'Select a section in the exam scope.',
                    ]);
                }

                $offering = $scope->offerings()
                    ->where('subject_offerings.id', $assessmentInput['subject_offering_id'])
                    ->where('subject_offerings.academic_section_id', $assessmentInput['academic_section_id'])
                    ->lockForUpdate()
                    ->first();

                if ($offering === null) {
                    throw ValidationException::withMessages([
                        "assessments.{$index}.subject_offering_id" => 'Select a subject offering in the exam session and section.',
                    ]);
                }
            }

            $exam = Exam::query()->create([
                'institution_id' => $institutionId,
                'campus_id' => $campusId,
                'academic_session_id' => $sessionId,
                'grade_scale_id' => $input['grade_scale_id'] ?? null,
                'name' => $input['name'],
                'code' => $input['code'],
                'exam_type' => $input['exam_type'],
                'board_code' => $input['board_code'] ?? null,
                'setup_version' => 1,
                'status' => 'draft',
                'starts_on' => $input['starts_on'],
                'ends_on' => $input['ends_on'],
                'weight_basis_points' => $input['weight_basis_points'] ?? 10000,
                'instructions' => $input['instructions'] ?? null,
            ]);

            foreach ($input['assessments'] as $assessmentInput) {
                $assessment = ExamAssessment::query()->create([
                    'exam_id' => $exam->getKey(),
                    'academic_section_id' => $assessmentInput['academic_section_id'],
                    'subject_offering_id' => $assessmentInput['subject_offering_id'],
                    'title' => $assessmentInput['title'],
                    'maximum_marks_scaled' => $this->scaleMarks($assessmentInput['maximum_marks']),
                    'pass_marks_scaled' => $this->scaleMarks($assessmentInput['pass_marks']),
                    'weight_basis_points' => $assessmentInput['weight_basis_points'] ?? 10000,
                    'starts_at' => $assessmentInput['starts_at'] ?? null,
                    'ends_at' => $assessmentInput['ends_at'] ?? null,
                    'room_code' => $assessmentInput['room_code'] ?? null,
                    'status' => 'scheduled',
                ]);

                if (! empty($assessmentInput['extension'])) {
                    AssessmentExtension::query()->create([
                        'exam_assessment_id' => $assessment->getKey(),
                        'extension_type' => $assessmentInput['extension']['type'],
                        'provider_code' => $assessmentInput['extension']['provider_code'] ?? null,
                        'configuration' => $assessmentInput['extension']['configuration'] ?? [],
                        'status' => 'active',
                        'version' => 1,
                    ]);
                }
            }

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'exam.setup.created',
                'aggregate_type' => 'exam',
                'aggregate_id' => $exam->getKey(),
                'after' => [
                    'code' => $exam->code,
                    'exam_type' => $exam->exam_type,
                    'board_code' => $exam->board_code,
                    'assessment_count' => count($input['assessments']),
                ],
                'metadata' => ['fixed_point_scale' => 100],
                'occurred_at' => now(),
            ]);

            return $exam->load('assessments');
        }, attempts: 3);
    }

    private function scaleMarks(string $value): int
    {
        [$whole, $decimal] = array_pad(explode('.', $value, 2), 2, '0');

        return ((int) $whole * 100) + (int) str_pad(substr($decimal, 0, 2), 2, '0');
    }
}
