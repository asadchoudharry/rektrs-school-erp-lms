<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Domain\Operations\Actions\RegisterFrontOfficeVisit;
use App\Domain\Operations\Actions\TransitionFrontOfficeVisit;
use App\Domain\Operations\Models\FrontOfficeVisit;
use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterFrontOfficeVisitRequest;
use App\Http\Requests\TransitionFrontOfficeVisitRequest;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class FrontOfficeOperationsController extends Controller
{
    public function visit(
        RegisterFrontOfficeVisitRequest $request,
        RegisterFrontOfficeVisit $register,
    ): JsonResponse {
        $result = $register->handle($request->user(), $request->validated());

        return response()->json(
            ['data' => $result['visit'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function transition(
        TransitionFrontOfficeVisitRequest $request,
        FrontOfficeVisit $visit,
        TransitionFrontOfficeVisit $transition,
    ): JsonResponse {
        $input = $request->validated();

        return response()->json([
            'data' => $transition->handle($request->user(), $visit, $input['to_status'], $input['evidence_checksum']),
        ]);
    }
}
