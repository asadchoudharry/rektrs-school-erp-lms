<?php

namespace App\Http\Controllers\Api\V1\AcademicOperations;

use App\Domain\AcademicOperations\Actions\SubmitAttendanceRegister;
use App\Http\Controllers\Controller;
use App\Http\Requests\SubmitAttendanceRegisterRequest;
use App\Http\Resources\AttendanceRegisterResource;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class AttendanceRegisterController extends Controller
{
    public function __invoke(
        SubmitAttendanceRegisterRequest $request,
        SubmitAttendanceRegister $submitAttendanceRegister,
    ): JsonResponse {
        $idempotencyKey = $request->header('Idempotency-Key');
        abort_unless(
            is_string($idempotencyKey) && strlen($idempotencyKey) >= 16,
            Response::HTTP_BAD_REQUEST,
            'A valid Idempotency-Key header is required.',
        );

        $result = $submitAttendanceRegister->handle(
            actor: $request->user(),
            input: $request->validated(),
            idempotencyKey: $idempotencyKey,
        );

        return (new AttendanceRegisterResource($result['register']))
            ->response()
            ->setStatusCode($result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }
}
