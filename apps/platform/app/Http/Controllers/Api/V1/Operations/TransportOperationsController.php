<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Domain\Operations\Actions\RecordTransportBoardingEvent;
use App\Domain\Operations\Models\TransportAssignment;
use App\Http\Controllers\Controller;
use App\Http\Requests\RecordTransportBoardingEventRequest;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class TransportOperationsController extends Controller
{
    public function event(
        RecordTransportBoardingEventRequest $request,
        TransportAssignment $assignment,
        RecordTransportBoardingEvent $record,
    ): JsonResponse {
        $result = $record->handle($request->user(), $assignment, $request->validated());

        return response()->json(
            ['data' => $result['event'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }
}
