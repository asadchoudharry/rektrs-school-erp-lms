<?php

namespace App\Http\Controllers\Api\V1\Sis;

use App\Domain\Sis\Actions\TransitionStudentLifecycle;
use App\Http\Controllers\Controller;
use App\Http\Requests\CloseStudentLifecycleRequest;
use App\Http\Requests\ReadmitStudentRequest;
use App\Http\Requests\TransferStudentRequest;
use App\Http\Resources\StudentResource;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class StudentLifecycleController extends Controller
{
    public function transfer(
        TransferStudentRequest $request,
        string $student,
        TransitionStudentLifecycle $transition,
    ): JsonResponse {
        return $this->respond($request, $student, 'transfer', $transition);
    }

    public function withdraw(
        CloseStudentLifecycleRequest $request,
        string $student,
        TransitionStudentLifecycle $transition,
    ): JsonResponse {
        return $this->respond($request, $student, 'withdrawal', $transition);
    }

    public function graduate(
        CloseStudentLifecycleRequest $request,
        string $student,
        TransitionStudentLifecycle $transition,
    ): JsonResponse {
        return $this->respond($request, $student, 'graduation', $transition);
    }

    public function readmit(
        ReadmitStudentRequest $request,
        string $student,
        TransitionStudentLifecycle $transition,
    ): JsonResponse {
        return $this->respond($request, $student, 'readmission', $transition);
    }

    private function respond(
        FormRequest $request,
        string $student,
        string $lifecycleTransition,
        TransitionStudentLifecycle $transition,
    ): JsonResponse {
        $idempotencyKey = $request->header('Idempotency-Key');

        abort_unless(
            is_string($idempotencyKey)
                && strlen($idempotencyKey) >= 16
                && strlen($idempotencyKey) <= 180,
            Response::HTTP_BAD_REQUEST,
            'A valid Idempotency-Key header is required.',
        );

        $result = $transition->handle(
            actor: $request->user(),
            studentId: $student,
            transition: $lifecycleTransition,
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
