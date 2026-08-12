<?php

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Learning\Actions\CreateLmsCourse;
use App\Domain\Learning\Actions\EnrollLmsStudent;
use App\Domain\Learning\Actions\PublishLmsCourse;
use App\Domain\Learning\Models\LmsCourse;
use App\Http\Controllers\Controller;
use App\Http\Requests\CreateLmsCourseRequest;
use App\Http\Requests\EnrollLmsStudentRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class LmsCourseController extends Controller
{
    public function store(CreateLmsCourseRequest $request, CreateLmsCourse $create): JsonResponse
    {
        return response()->json(
            ['data' => $create->handle($request->user(), $request->validated())],
            Response::HTTP_CREATED,
        );
    }

    public function publish(Request $request, LmsCourse $course, PublishLmsCourse $publish): JsonResponse
    {
        abort_unless($request->user()?->can('lms.courses.publish'), Response::HTTP_FORBIDDEN);

        return response()->json(['data' => $publish->handle($request->user(), $course)]);
    }

    public function enroll(
        EnrollLmsStudentRequest $request,
        LmsCourse $course,
        EnrollLmsStudent $enroll,
    ): JsonResponse {
        $result = $enroll->handle($request->user(), $course, $request->validated());

        return response()->json(
            ['data' => $result['enrollment'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }
}
