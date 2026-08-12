<?php

namespace App\Http\Controllers\Api\V1\AcademicOperations;

use App\Domain\AcademicOperations\Actions\AcknowledgeResultPublication;
use App\Domain\AcademicOperations\Models\ResultPublication;
use App\Http\Controllers\Controller;
use App\Http\Requests\AcknowledgeResultPublicationRequest;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class ResultAcknowledgementController extends Controller
{
    public function __invoke(
        AcknowledgeResultPublicationRequest $request,
        ResultPublication $publication,
        AcknowledgeResultPublication $action,
    ): JsonResponse {
        $receipt = $action->handle(
            actor: $request->user(),
            publication: $publication,
            input: $request->validated(),
        );

        return response()->json([
            'data' => [
                'type' => 'result_acknowledgements',
                'id' => $receipt->getKey(),
                'attributes' => [
                    'channel' => $receipt->channel,
                    'acknowledged_at' => $receipt->acknowledged_at->toIso8601String(),
                ],
            ],
        ], Response::HTTP_CREATED);
    }
}
