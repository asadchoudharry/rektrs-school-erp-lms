<?php

namespace App\Http\Controllers\Api\V1\AcademicOperations;

use App\Domain\AcademicOperations\Actions\CreateExamSetup;
use App\Http\Controllers\Controller;
use App\Http\Requests\CreateExamSetupRequest;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class ExamSetupController extends Controller
{
    public function __invoke(
        CreateExamSetupRequest $request,
        CreateExamSetup $action,
    ): JsonResponse {
        $exam = $action->handle($request->user(), $request->validated());

        return response()->json([
            'data' => [
                'type' => 'exams',
                'id' => $exam->getKey(),
                'attributes' => [
                    'name' => $exam->name,
                    'code' => $exam->code,
                    'exam_type' => $exam->exam_type,
                    'board_code' => $exam->board_code,
                    'status' => $exam->status,
                    'setup_version' => $exam->setup_version,
                    'assessments' => $exam->assessments,
                ],
            ],
        ], Response::HTTP_CREATED);
    }
}
