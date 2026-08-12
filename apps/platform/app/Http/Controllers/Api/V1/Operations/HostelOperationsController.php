<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Domain\Operations\Actions\AllocateHostelBed;
use App\Domain\Operations\Models\HostelRoom;
use App\Http\Controllers\Controller;
use App\Http\Requests\AllocateHostelBedRequest;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class HostelOperationsController extends Controller
{
    public function allocate(
        AllocateHostelBedRequest $request,
        HostelRoom $room,
        AllocateHostelBed $allocate,
    ): JsonResponse {
        $result = $allocate->handle($request->user(), $room, $request->validated());

        return response()->json(
            ['data' => $result['allocation'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }
}
