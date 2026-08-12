<?php

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Learning\Actions\GradeLmsSubmission;
use App\Domain\Learning\Actions\SubmitLmsAssignment;
use App\Domain\Learning\Actions\SubmitLmsQuizAttempt;
use App\Domain\Learning\Models\LmsAssignment;
use App\Domain\Learning\Models\LmsQuiz;
use App\Domain\Learning\Models\LmsSubmission;
use App\Http\Controllers\Controller;
use App\Http\Requests\GradeLmsSubmissionRequest;
use App\Http\Requests\SubmitLmsAssignmentRequest;
use App\Http\Requests\SubmitLmsQuizAttemptRequest;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class LmsAssessmentController extends Controller
{
    public function submitAssignment(
        SubmitLmsAssignmentRequest $request,
        LmsAssignment $assignment,
        SubmitLmsAssignment $submit,
    ): JsonResponse {
        $result = $submit->handle($request->user(), $assignment, $request->validated());

        return response()->json(
            ['data' => $result['submission'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function gradeSubmission(
        GradeLmsSubmissionRequest $request,
        LmsSubmission $submission,
        GradeLmsSubmission $grade,
    ): JsonResponse {
        return response()->json(['data' => $grade->handle($request->user(), $submission, $request->validated())]);
    }

    public function submitQuiz(
        SubmitLmsQuizAttemptRequest $request,
        LmsQuiz $quiz,
        SubmitLmsQuizAttempt $submit,
    ): JsonResponse {
        $result = $submit->handle($request->user(), $quiz, $request->validated());

        return response()->json(
            ['data' => $result['attempt'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }
}
