<?php

namespace App\Http\Controllers\Api\V1\Admissions;

use App\Domain\Admissions\Actions\ConvertAcceptedAdmission;
use App\Domain\Admissions\Actions\SubmitAdmissionApplication;
use App\Domain\Admissions\Actions\TransitionAdmissionApplication;
use App\Domain\Admissions\Models\AdmissionApplication;
use App\Http\Controllers\Controller;
use App\Http\Requests\ConvertAcceptedAdmissionRequest;
use App\Http\Requests\SubmitAdmissionApplicationRequest;
use App\Http\Requests\TransitionAdmissionApplicationRequest;
use App\Http\Resources\AdmissionEnrollmentConversionResource;
use App\Http\Resources\AdmissionApplicationResource;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class AdmissionApplicationController extends Controller
{
    public function store(
        SubmitAdmissionApplicationRequest $request,
        SubmitAdmissionApplication $submit,
    ): JsonResponse {
        $idempotencyKey = $request->header('Idempotency-Key');
        abort_unless(
            is_string($idempotencyKey)
                && strlen($idempotencyKey) >= 16
                && strlen($idempotencyKey) <= 180,
            Response::HTTP_BAD_REQUEST,
            'A valid Idempotency-Key header is required.',
        );

        $result = $submit->handle($request->user(), $request->validated(), $idempotencyKey);

        return (new AdmissionApplicationResource($result['application']))
            ->response()
            ->setStatusCode($result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function transition(
        TransitionAdmissionApplicationRequest $request,
        AdmissionApplication $application,
        TransitionAdmissionApplication $transition,
    ): AdmissionApplicationResource {
        return new AdmissionApplicationResource(
            $transition->handle($request->user(), $application, $request->validated()),
        );
    }

    public function convert(
        ConvertAcceptedAdmissionRequest $request,
        AdmissionApplication $application,
        ConvertAcceptedAdmission $convert,
    ): JsonResponse {
        $idempotencyKey = $request->header('Idempotency-Key');
        abort_unless(
            is_string($idempotencyKey)
                && strlen($idempotencyKey) >= 16
                && strlen($idempotencyKey) <= 180,
            Response::HTTP_BAD_REQUEST,
            'A valid Idempotency-Key header is required.',
        );

        $result = $convert->handle(
            actor: $request->user(),
            application: $application,
            input: $request->validated(),
            idempotencyKey: $idempotencyKey,
        );

        return (new AdmissionEnrollmentConversionResource($result))
            ->response()
            ->setStatusCode($result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }
}
