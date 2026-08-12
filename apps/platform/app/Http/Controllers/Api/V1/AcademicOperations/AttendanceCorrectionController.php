<?php

namespace App\Http\Controllers\Api\V1\AcademicOperations;

use App\Domain\AcademicOperations\Actions\DecideAttendanceCorrection;
use App\Domain\AcademicOperations\Actions\RequestAttendanceCorrection;
use App\Domain\AcademicOperations\Models\AttendanceCorrection;
use App\Domain\AcademicOperations\Models\AttendanceEntry;
use App\Http\Controllers\Controller;
use App\Http\Requests\DecideAttendanceCorrectionRequest;
use App\Http\Requests\RequestAttendanceCorrectionRequest;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class AttendanceCorrectionController extends Controller
{
    public function store(
        RequestAttendanceCorrectionRequest $request,
        AttendanceEntry $entry,
        RequestAttendanceCorrection $action,
    ): JsonResponse {
        $correction = $action->handle(
            actor: $request->user(),
            entry: $entry,
            toStatus: $request->string('to_status')->toString(),
            reason: $request->string('reason')->toString(),
        );

        return response()->json([
            'data' => [
                'type' => 'attendance_corrections',
                'id' => $correction->getKey(),
                'attributes' => [
                    'from_status' => $correction->from_status,
                    'to_status' => $correction->to_status,
                    'status' => $correction->status,
                ],
            ],
        ], Response::HTTP_CREATED);
    }

    public function decide(
        DecideAttendanceCorrectionRequest $request,
        AttendanceCorrection $correction,
        DecideAttendanceCorrection $action,
    ): JsonResponse {
        $correction = $action->handle(
            actor: $request->user(),
            correction: $correction,
            decision: $request->string('decision')->toString(),
            decisionReason: $request->input('decision_reason'),
        );

        return response()->json([
            'data' => [
                'type' => 'attendance_corrections',
                'id' => $correction->getKey(),
                'attributes' => ['status' => $correction->status],
            ],
        ]);
    }
}
