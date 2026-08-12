<?php

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Learning\Actions\RecordLiveAttendanceEvent;
use App\Domain\Learning\Actions\ScheduleLiveClass;
use App\Domain\Learning\Models\LiveClassSession;
use App\Http\Controllers\Controller;
use App\Http\Requests\RecordLiveAttendanceEventRequest;
use App\Http\Requests\ScheduleLiveClassRequest;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class LiveClassController extends Controller
{
    public function store(ScheduleLiveClassRequest $request, ScheduleLiveClass $schedule): JsonResponse
    {
        $result = $schedule->handle($request->user(), $request->validated());

        return response()->json(
            ['data' => $result['session'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function attendance(
        RecordLiveAttendanceEventRequest $request,
        LiveClassSession $session,
        RecordLiveAttendanceEvent $record,
    ): JsonResponse {
        $result = $record->handle($request->user(), $session, $request->validated());

        return response()->json(
            ['data' => $result['event'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }
}
