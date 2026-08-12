<?php

namespace App\Http\Controllers\Api\V1\AcademicOperations;

use App\Domain\AcademicOperations\Actions\RecordAssessmentMarks;
use App\Domain\AcademicOperations\Models\ExamAssessment;
use App\Http\Controllers\Controller;
use App\Http\Requests\RecordAssessmentMarksRequest;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class AssessmentMarksController extends Controller
{
    public function store(
        RecordAssessmentMarksRequest $request,
        ExamAssessment $assessment,
        RecordAssessmentMarks $recordAssessmentMarks,
    ): JsonResponse {
        $results = $recordAssessmentMarks->handle(
            actor: $request->user(),
            assessment: $assessment,
            rows: $request->validated('results'),
        );

        return response()->json([
            'data' => collect($results)->map(fn ($result): array => [
                'type' => 'assessment_results',
                'id' => $result->getKey(),
                'attributes' => [
                    'enrollment_id' => $result->enrollment_id,
                    'marks_scaled' => $result->marks_scaled,
                    'percentage_basis_points' => $result->percentage_basis_points,
                    'grade_code' => $result->grade_code,
                    'attendance_status' => $result->attendance_status,
                    'version' => $result->version,
                ],
            ])->all(),
        ], Response::HTTP_OK);
    }
}
