<?php

namespace App\Http\Controllers\Api\V1\Academics;

use App\Domain\Academics\Actions\CreateAcademicSession;
use App\Http\Controllers\Controller;
use App\Http\Requests\CreateAcademicSessionRequest;
use App\Http\Resources\AcademicSessionResource;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class AcademicSessionController extends Controller
{
    public function store(
        CreateAcademicSessionRequest $request,
        CreateAcademicSession $createAcademicSession,
    ): JsonResponse {
        $session = $createAcademicSession->handle(
            actor: $request->user(),
            input: $request->validated(),
        );

        return (new AcademicSessionResource($session))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
