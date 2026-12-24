<?php

namespace App\Http\Controllers\Api\V1\Sis;

use App\Domain\Sis\Actions\DecideStudentProfileCorrection;
use App\Domain\Sis\Actions\RequestStudentProfileCorrection;
use App\Domain\Sis\Models\StudentProfileCorrectionRequest as Correction;
use App\Http\Controllers\Controller;
use App\Http\Requests\DecideStudentProfileCorrectionRequest;
use App\Http\Requests\RequestStudentProfileCorrectionRequest;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class StudentProfileCorrectionController extends Controller
{
    public function store(
        RequestStudentProfileCorrectionRequest $request,
        string $student,
        RequestStudentProfileCorrection $action,
    ): JsonResponse {
        $idempotencyKey = $request->header('Idempotency-Key');
        abort_unless(
            is_string($idempotencyKey) && strlen($idempotencyKey) >= 16 && strlen($idempotencyKey) <= 180,
            Response::HTTP_BAD_REQUEST,
            'A valid Idempotency-Key header is required.',
        );

        $result = $action->handle(
            actor: $request->user(),
            studentId: $student,
            input: $request->validated(),
            idempotencyKey: $idempotencyKey,
        );

        return response()->json([
            'data' => $this->resource($result['correction']),
        ], $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function decide(
        DecideStudentProfileCorrectionRequest $request,
        Correction $correction,
        DecideStudentProfileCorrection $action,
    ): JsonResponse {
        $correction = $action->handle(
            actor: $request->user(),
            correction: $correction,
            decision: $request->string('decision')->toString(),
            decisionReason: $request->input('decision_reason'),
        );

        return response()->json(['data' => $this->resource($correction)]);
    }

    /** @return array<string, mixed> */
    private function resource(Correction $correction): array
    {
        return [
            'type' => 'student_profile_corrections',
            'id' => $correction->getKey(),
            'attributes' => [
                'student_id' => $correction->student_id,
                'guardian_id' => $correction->guardian_id,
                'household_id' => $correction->household_id,
                'change_keys' => $correction->change_keys,
                'status' => $correction->status,
                'expected_student_version' => $correction->expected_student_version,
                'requested_at' => $this->isoString($correction->requested_at),
                'decided_at' => $this->isoString($correction->decided_at),
            ],
        ];
    }

    private function isoString(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format(DATE_ATOM);
        }

        return $value === null ? null : (string) $value;
    }
}
