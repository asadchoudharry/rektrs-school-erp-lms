<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Domain\Operations\Actions\RecordInventoryMovement;
use App\Domain\Operations\Models\InventoryItem;
use App\Http\Controllers\Controller;
use App\Http\Requests\RecordInventoryMovementRequest;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class InventoryOperationsController extends Controller
{
    public function movement(
        RecordInventoryMovementRequest $request,
        InventoryItem $item,
        RecordInventoryMovement $record,
    ): JsonResponse {
        $result = $record->handle($request->user(), $item, $request->validated());

        return response()->json(
            ['data' => $result['movement'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }
}
