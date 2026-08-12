<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\PlatformBilling\Actions\ApprovePlanVersion;
use App\Domain\PlatformBilling\Actions\ApproveSubscriptionChange;
use App\Domain\PlatformBilling\Actions\IssuePlatformInvoice;
use App\Domain\PlatformBilling\Actions\ProcessPlatformBillingGatewayEvent;
use App\Domain\PlatformBilling\Actions\RecordPlatformBillingReconciliation;
use App\Domain\PlatformBilling\Actions\RequestSubscriptionChange;
use App\Domain\PlatformBilling\Actions\StagePlanVersion;
use App\Domain\PlatformBilling\Contracts\PlatformBillingGatewayVerifier;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class PlatformBillingController extends Controller
{
    public function stagePlan(Request $request, string $plan, StagePlanVersion $action): JsonResponse
    {
        $input = $request->validate([
            'version_key' => ['required', 'string', 'min:16', 'max:180'],
            'currency' => ['required', 'string', 'size:3'],
            'billing_cycle' => ['required', Rule::in(['month', 'year'])],
            'price_minor' => ['required', 'integer', 'min:0'],
            'tax_behavior' => ['required', Rule::in(['exclusive', 'inclusive', 'exempt'])],
            'entitlements' => ['required', 'array', 'min:1', 'max:120'],
            'entitlements.*' => ['string', 'max:120', 'distinct'],
            'limits' => ['required', 'array', 'max:120'],
            'effective_at' => ['nullable', 'date'],
        ]);
        $result = $action->handle($request->user(), $plan, $input);

        return response()->json(
            ['data' => $result['version'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function approvePlan(Request $request, string $version, ApprovePlanVersion $action): JsonResponse
    {
        $input = $request->validate([
            'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]);

        return response()->json([
            'data' => $action->handle($request->user(), $version, $input['approval_evidence_checksum']),
        ]);
    }

    public function requestSubscriptionChange(
        Request $request,
        string $subscription,
        RequestSubscriptionChange $action,
    ): JsonResponse {
        $input = $request->validate([
            'request_key' => ['required', 'string', 'min:16', 'max:180'],
            'to_plan_version_id' => ['required', 'uuid'],
            'expected_subscription_version' => ['required', 'integer', 'min:1'],
            'effective_timing' => ['required', Rule::in(['immediate', 'next_cycle'])],
        ]);
        $result = $action->handle($request->user(), $subscription, $input);

        return response()->json(
            ['data' => $result['change'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function approveSubscriptionChange(
        Request $request,
        string $change,
        ApproveSubscriptionChange $action,
    ): JsonResponse {
        $input = $request->validate([
            'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]);

        return response()->json([
            'data' => $action->handle($request->user(), $change, $input['approval_evidence_checksum']),
        ]);
    }

    public function issueInvoice(
        Request $request,
        string $subscription,
        IssuePlatformInvoice $action,
    ): JsonResponse {
        $input = $request->validate([
            'invoice_key' => ['required', 'string', 'min:16', 'max:180'],
            'tax_profile_key' => ['required', 'string', 'max:80'],
            'issued_at' => ['required', 'date'],
            'due_at' => ['required', 'date', 'after_or_equal:issued_at'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.line_key' => ['required', 'string', 'max:120', 'distinct'],
            'lines.*.line_type' => ['required', Rule::in(['subscription', 'usage', 'adjustment'])],
            'lines.*.description' => ['required', 'string', 'max:240'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'lines.*.unit_amount_minor' => ['required', 'integer', 'min:1'],
            'lines.*.tax_amount_minor' => ['required', 'integer', 'min:0'],
            'lines.*.source_reference_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'lines.*.service_period_starts_at' => ['required', 'date'],
            'lines.*.service_period_ends_at' => ['required', 'date', 'after:lines.*.service_period_starts_at'],
        ]);
        $result = $action->handle($request->user(), $subscription, $input);

        return response()->json(
            ['data' => $result['invoice'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function gatewayEvent(
        Request $request,
        ProcessPlatformBillingGatewayEvent $action,
        PlatformBillingGatewayVerifier $verifier,
    ): JsonResponse {
        $input = $request->validate([
            'provider' => ['required', Rule::in(['stripe', 'paypal', 'jazzcash', 'easypaisa', 'twocheckout'])],
            'provider_event_id' => ['required', 'string', 'min:8', 'max:180'],
            'event_type' => ['required', 'string', 'max:64'],
            'platform_invoice_id' => ['required', 'uuid'],
            'amount_minor' => ['required', 'integer', 'min:1'],
            'currency' => ['required', 'string', 'size:3'],
            'payload_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'signature_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'received_at' => ['required', 'date'],
        ]);
        $signature = $request->header('X-Provider-Signature');
        abort_unless(is_string($signature) && strlen($signature) >= 16, 400, 'Provider signature header is required.');
        $result = $action->handle($request->user(), $input, $signature, $verifier);

        return response()->json(
            ['data' => $result['event'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function reconcile(
        Request $request,
        RecordPlatformBillingReconciliation $action,
    ): JsonResponse {
        $input = $request->validate([
            'run_key' => ['required', 'string', 'min:16', 'max:180'],
            'source_system' => ['required', 'string', 'max:80'],
            'source_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'source_row_count' => ['required', 'integer', 'min:1'],
            'target_row_count' => ['required', 'integer', 'min:0'],
            'invoice_total_minor' => ['required', 'integer', 'min:0'],
            'ledger_debit_minor' => ['required', 'integer', 'min:0'],
            'ledger_credit_minor' => ['required', 'integer', 'min:0'],
            'gateway_event_count' => ['required', 'integer', 'min:0'],
            'unmatched_gateway_event_count' => ['required', 'integer', 'min:0'],
            'blocking_item_count' => ['required', 'integer', 'min:0'],
            'report_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'reconciled_at' => ['required', 'date'],
        ]);
        $result = $action->handle($request->user(), $input);

        return response()->json(
            ['data' => $result['run'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }
}
