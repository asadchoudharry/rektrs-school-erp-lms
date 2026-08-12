<?php

namespace App\Http\Controllers\Api\V1\Sis;

use App\Domain\Sis\Actions\PromoteStudent;
use App\Http\Controllers\Controller;
use App\Http\Requests\PromoteStudentRequest;
use App\Http\Resources\StudentResource;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class StudentPromotionController extends Controller
{
    public function __invoke(
        PromoteStudentRequest $request,
        string $student,
        PromoteStudent $promoteStudent,
    ): JsonResponse {
        $idempotencyKey = $request->header('Idempotency-Key');

        abort_unless(
            is_string($idempotencyKey)
                && strlen($idempotencyKey) >= 16
                && strlen($idempotencyKey) <= 180,
            Response::HTTP_BAD_REQUEST,
            'A valid Idempotency-Key header is required.',
        );

        $result = $promoteStudent->handle(
            actor: $request->user(),
            studentId: $student,
            input: $request->validated(),
            idempotencyKey: $idempotencyKey,
        );

        return (new StudentResource($result['student']))
            ->response()
            ->setStatusCode(
                $result['replayed']
                    ? Response::HTTP_OK
                    : Response::HTTP_CREATED,
            );
    }
}
