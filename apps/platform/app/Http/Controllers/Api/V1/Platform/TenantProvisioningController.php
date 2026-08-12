<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\ControlPlane\Actions\ProvisionTenant;
use App\Http\Controllers\Controller;
use App\Http\Requests\ProvisionTenantRequest;
use App\Http\Resources\TenantResource;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class TenantProvisioningController extends Controller
{
    public function __invoke(
        ProvisionTenantRequest $request,
        ProvisionTenant $provisionTenant,
    ): JsonResponse {
        $idempotencyKey = $request->header('Idempotency-Key');

        abort_unless(
            is_string($idempotencyKey) && strlen($idempotencyKey) >= 16,
            Response::HTTP_BAD_REQUEST,
            'A valid Idempotency-Key header is required.',
        );

        $result = $provisionTenant->handle(
            actor: $request->user(),
            input: $request->validated(),
            idempotencyKey: $idempotencyKey,
        );

        return (new TenantResource($result['tenant']))
            ->response()
            ->setStatusCode(
                $result['replayed']
                    ? Response::HTTP_OK
                    : Response::HTTP_CREATED,
            );
    }
}

