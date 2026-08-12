<?php

namespace App\Http\Controllers\Api\V1\AcademicOperations;

use App\Domain\AcademicOperations\Actions\TransitionExamResults;
use App\Domain\AcademicOperations\Models\Exam;
use App\Http\Controllers\Controller;
use App\Http\Requests\TransitionExamResultsRequest;
use App\Http\Resources\ExamResource;

final class ExamResultTransitionController extends Controller
{
    public function lock(
        TransitionExamResultsRequest $request,
        Exam $exam,
        TransitionExamResults $transition,
    ): ExamResource {
        return new ExamResource($transition->handle($request->user(), $exam, 'lock'));
    }

    public function approve(
        TransitionExamResultsRequest $request,
        Exam $exam,
        TransitionExamResults $transition,
    ): ExamResource {
        return new ExamResource($transition->handle($request->user(), $exam, 'approve'));
    }

    public function publish(
        TransitionExamResultsRequest $request,
        Exam $exam,
        TransitionExamResults $transition,
    ): ExamResource {
        return new ExamResource(
            $transition->handle($request->user(), $exam, 'publish', $request->validated()),
        );
    }
}
