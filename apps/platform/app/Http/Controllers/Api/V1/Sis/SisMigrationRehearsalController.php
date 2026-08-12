<?php

namespace App\Http\Controllers\Api\V1\Sis;

use App\Domain\Sis\Actions\RecordSisMigrationRehearsal;
use App\Http\Controllers\Controller;
use App\Http\Requests\RecordSisMigrationRehearsalRequest;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class SisMigrationRehearsalController extends Controller
{
    public function __invoke(
        RecordSisMigrationRehearsalRequest $request,
        RecordSisMigrationRehearsal $recordRehearsal,
    ): JsonResponse {
        $result = $recordRehearsal->handle(
            actor: $request->user(),
            report: $request->validated(),
        );

        return response()->json([
            'data' => [
                'type' => 'sis_migration_batches',
                'id' => $result['batch_id'],
                'attributes' => [
                    'replayed' => $result['replayed'],
                    'status' => 'recorded',
                ],
            ],
        ], $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }
}
