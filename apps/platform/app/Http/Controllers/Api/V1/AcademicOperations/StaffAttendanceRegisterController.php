<?php

namespace App\Http\Controllers\Api\V1\AcademicOperations;

use App\Domain\AcademicOperations\Actions\SubmitStaffAttendanceRegister;
use App\Http\Controllers\Controller;
use App\Http\Requests\SubmitStaffAttendanceRegisterRequest;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class StaffAttendanceRegisterController extends Controller
{
    public function __invoke(
        SubmitStaffAttendanceRegisterRequest $request,
        SubmitStaffAttendanceRegister $action,
    ): JsonResponse {
        $idempotencyKey = $request->header('Idempotency-Key');
        abort_unless(
            is_string($idempotencyKey) && strlen($idempotencyKey) >= 16,
            Response::HTTP_BAD_REQUEST,
            'A valid Idempotency-Key header is required.',
        );

        $register = $action->handle(
            actor: $request->user(),
            input: $request->validated(),
            idempotencyKey: $idempotencyKey,
        );

        return response()->json([
            'data' => [
                'type' => 'staff_attendance_registers',
                'id' => $register->getKey(),
                'attributes' => [
                    'attendance_on' => $register->attendance_on->toDateString(),
                    'status' => $register->status,
                    'entries' => $register->entries,
                ],
            ],
        ], Response::HTTP_CREATED);
    }
}
