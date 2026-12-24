<?php

namespace App\Http\Controllers\Api\V1\Finance;

use App\Domain\Finance\Actions\AssignFeePlan;
use App\Domain\Finance\Actions\BulkAssignFeePlan;
use App\Domain\Finance\Actions\CloseFinanceAccountingPeriod;
use App\Domain\Finance\Actions\DownloadFinanceReceipt;
use App\Domain\Finance\Actions\QueueFinanceExport;
use App\Domain\Finance\Actions\QueueFinanceReceipt;
use App\Domain\Finance\Actions\ScheduleFeeReminderCampaign;
use App\Domain\Finance\Models\FamilyAccount;
use App\Domain\Finance\Models\FeeAssignment;
use App\Domain\Finance\Models\FeePlan;
use App\Domain\Finance\Models\FeeReminderCampaign;
use App\Domain\Finance\Models\FinanceAccountingPeriod;
use App\Domain\Finance\Models\FinancePayment;
use App\Http\Controllers\Controller;
use App\Http\Requests\AssignFeePlanRequest;
use App\Http\Requests\BulkAssignFeePlanRequest;
use App\Http\Requests\CreateFeeReminderCampaignRequest;
use App\Http\Requests\DecideFeeReminderCampaignRequest;
use App\Http\Requests\DecideFinancePeriodRequest;
use App\Http\Requests\QueueFinanceExportRequest;
use App\Http\Requests\QueueFinanceReceiptRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class FinanceOperationsController extends Controller
{
    public function assign(
        AssignFeePlanRequest $request,
        FeePlan $plan,
        AssignFeePlan $assign,
    ): JsonResponse {
        $account = FamilyAccount::query()->findOrFail($request->validated('family_account_id'));
        $result = $assign->handle($request->user(), $plan, $account, $request->validated());

        return response()->json(
            ['data' => $result['assignment'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function bulkAssign(
        BulkAssignFeePlanRequest $request,
        FeePlan $plan,
        BulkAssignFeePlan $assign,
    ): JsonResponse {
        $actor = $request->user();
        abort_unless($actor instanceof User, Response::HTTP_FORBIDDEN);

        $result = $assign->handle($actor, $plan, $request->validated());
        $status = $result['created_count'] > 0
            ? Response::HTTP_CREATED
            : Response::HTTP_OK;

        return response()->json([
            'data' => array_map(
                fn (array $item): FeeAssignment => $item['assignment'],
                $result['assignments'],
            ),
            'meta' => [
                'created_count' => $result['created_count'],
                'replayed_count' => $result['replayed_count'],
                'total_count' => count($result['assignments']),
            ],
        ], $status);
    }

    public function receipt(
        QueueFinanceReceiptRequest $request,
        FinancePayment $payment,
        QueueFinanceReceipt $queue,
    ): JsonResponse {
        return response()->json(
            ['data' => $queue->handle($request->user(), $payment, $request->validated())],
            Response::HTTP_ACCEPTED,
        );
    }

    public function receiptArtifact(
        Request $request,
        string $receipt,
        DownloadFinanceReceipt $download,
    ): Response {
        $artifact = $download->handle($request->user(), $receipt);

        return response($artifact['content'], Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$artifact['filename'].'"',
            'Content-Length' => (string) strlen($artifact['content']),
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'X-Receipt-SHA256' => $artifact['checksum'],
        ]);
    }

    public function createReminder(
        CreateFeeReminderCampaignRequest $request,
        ScheduleFeeReminderCampaign $schedule,
    ): JsonResponse {
        return response()->json(
            ['data' => $schedule->create($request->user(), $request->validated())],
            Response::HTTP_CREATED,
        );
    }

    public function decideReminder(
        DecideFeeReminderCampaignRequest $request,
        FeeReminderCampaign $campaign,
        ScheduleFeeReminderCampaign $schedule,
    ): JsonResponse {
        return response()->json([
            'data' => $schedule->decide($request->user(), $campaign, $request->validated('decision')),
        ]);
    }

    public function requestPeriodClose(
        Request $request,
        FinanceAccountingPeriod $period,
        CloseFinanceAccountingPeriod $close,
    ): JsonResponse {
        abort_unless(
            $request->user()?->can('finance.accounting_periods.request_close'),
            Response::HTTP_FORBIDDEN,
        );

        return response()->json(['data' => $close->request($request->user(), $period)]);
    }

    public function decidePeriodClose(
        DecideFinancePeriodRequest $request,
        FinanceAccountingPeriod $period,
        CloseFinanceAccountingPeriod $close,
    ): JsonResponse {
        return response()->json([
            'data' => $close->decide($request->user(), $period, $request->validated('decision')),
        ]);
    }

    public function export(
        QueueFinanceExportRequest $request,
        QueueFinanceExport $queue,
    ): JsonResponse {
        return response()->json(
            ['data' => $queue->handle($request->user(), $request->validated())],
            Response::HTTP_ACCEPTED,
        );
    }
}
