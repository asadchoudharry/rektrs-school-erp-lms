<?php

namespace App\Http\Controllers\Api\V1\Finance;

use App\Domain\Finance\Actions\DecideFinanceAdjustment;
use App\Domain\Finance\Models\FeeConcession;
use App\Domain\Finance\Models\FinanceRefund;
use App\Http\Controllers\Controller;
use App\Http\Requests\DecideFinanceAdjustmentRequest;
use Illuminate\Http\JsonResponse;

final class FinanceAdjustmentController extends Controller
{
    public function concession(
        DecideFinanceAdjustmentRequest $request,
        FeeConcession $concession,
        DecideFinanceAdjustment $decide,
    ): JsonResponse {
        return response()->json([
            'data' => $decide->decideConcession(
                $request->user(),
                $concession,
                $request->validated('decision'),
            ),
        ]);
    }

    public function refund(
        DecideFinanceAdjustmentRequest $request,
        FinanceRefund $refund,
        DecideFinanceAdjustment $decide,
    ): JsonResponse {
        return response()->json([
            'data' => $decide->decideRefund(
                $request->user(),
                $refund,
                $request->validated('decision'),
            ),
        ]);
    }
}
