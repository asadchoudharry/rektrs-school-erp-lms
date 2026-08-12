<?php

namespace App\Http\Controllers\Api\V1\AcademicOperations;

use App\Domain\AcademicOperations\Actions\CreateTimetableEntry;
use App\Http\Controllers\Controller;
use App\Http\Requests\CreateTimetableEntryRequest;
use App\Http\Resources\TimetableEntryResource;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class TimetableEntryController extends Controller
{
    public function __invoke(
        CreateTimetableEntryRequest $request,
        CreateTimetableEntry $createTimetableEntry,
    ): JsonResponse {
        $idempotencyKey = $request->header('Idempotency-Key');
        abort_unless(
            is_string($idempotencyKey) && strlen($idempotencyKey) >= 16,
            Response::HTTP_BAD_REQUEST,
            'A valid Idempotency-Key header is required.',
        );

        $result = $createTimetableEntry->handle(
            actor: $request->user(),
            input: $request->validated(),
            idempotencyKey: $idempotencyKey,
        );

        return (new TimetableEntryResource($result['entry']))
            ->additional(['meta' => ['conflicts' => $result['conflicts']]])
            ->response()
            ->setStatusCode($result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }
}
