<?php

namespace App\Http\Controllers\Api\V1\Finance;

use App\Domain\Finance\Actions\PostFamilyInvoice;
use App\Domain\Finance\Actions\RecordFamilyPayment;
use App\Domain\Finance\Models\FamilyAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\PostFamilyInvoiceRequest;
use App\Http\Requests\RecordFamilyPaymentRequest;
use App\Http\Resources\FinanceDocumentResource;
use App\Http\Resources\FinancePaymentResource;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class FamilyFinanceController extends Controller
{
    public function invoice(
        PostFamilyInvoiceRequest $request,
        FamilyAccount $account,
        PostFamilyInvoice $post,
    ): JsonResponse {
        $idempotencyKey = $request->header('Idempotency-Key');
        abort_unless(
            is_string($idempotencyKey)
                && strlen($idempotencyKey) >= 16
                && strlen($idempotencyKey) <= 180,
            Response::HTTP_BAD_REQUEST,
            'A valid Idempotency-Key header is required.',
        );
        $result = $post->handle($request->user(), $account, $request->validated(), $idempotencyKey);

        return (new FinanceDocumentResource($result['document']))
            ->response()
            ->setStatusCode($result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function payment(
        RecordFamilyPaymentRequest $request,
        FamilyAccount $account,
        RecordFamilyPayment $record,
    ): JsonResponse {
        $idempotencyKey = $request->header('Idempotency-Key');
        abort_unless(
            is_string($idempotencyKey)
                && strlen($idempotencyKey) >= 16
                && strlen($idempotencyKey) <= 180,
            Response::HTTP_BAD_REQUEST,
            'A valid Idempotency-Key header is required.',
        );
        $result = $record->handle($request->user(), $account, $request->validated(), $idempotencyKey);

        return (new FinancePaymentResource($result['payment']))
            ->response()
            ->setStatusCode($result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }
}
