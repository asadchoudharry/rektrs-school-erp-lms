<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\Entitlements\Actions\ApproveEntitlementPolicyVersion;
use App\Domain\Entitlements\Actions\ApproveTenantEntitlementOverride;
use App\Domain\Entitlements\Actions\ApproveTenantFeatureControl;
use App\Domain\Entitlements\Actions\RecordEntitlementReconciliation;
use App\Domain\Entitlements\Actions\RecordTenantUsageEvent;
use App\Domain\Entitlements\Actions\RequestTenantEntitlementOverride;
use App\Domain\Entitlements\Actions\RequestTenantFeatureControl;
use App\Domain\Entitlements\Actions\StageEntitlementPolicyVersion;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class PlatformEntitlementController extends Controller
{
    public function stagePolicy(
        Request $request,
        string $plan,
        StageEntitlementPolicyVersion $action,
    ): JsonResponse {
        $input = $request->validate([
            'policy_key' => ['required', 'string', 'min:16', 'max:180'],
            'features' => ['required', 'array', 'min:1', 'max:160'],
            'features.*.feature_key' => ['required', 'string', 'max:120', 'distinct'],
            'features.*.enabled' => ['required', 'boolean'],
            'quota_limits' => ['required', 'array', 'max:160'],
            'effective_at' => ['nullable', 'date'],
        ]);
        $result = $action->handle($request->user(), $plan, $input);

        return response()->json(
            ['data' => $result['version'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function approvePolicy(
        Request $request,
        string $version,
        ApproveEntitlementPolicyVersion $action,
    ): JsonResponse {
        $input = $request->validate([
            'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]);

        return response()->json([
            'data' => $action->handle($request->user(), $version, $input['approval_evidence_checksum']),
        ]);
    }

    public function requestOverride(
        Request $request,
        string $tenant,
        RequestTenantEntitlementOverride $action,
    ): JsonResponse {
        $input = $request->validate([
            'request_key' => ['required', 'string', 'min:16', 'max:180'],
            'feature_key' => ['required', 'string', 'max:120'],
            'desired_enabled' => ['required', 'boolean'],
            'desired_limits' => ['required', 'array', 'max:80'],
            'reason_code' => ['required', Rule::in(['contract', 'pilot', 'accessibility', 'migration', 'service_recovery'])],
            'expected_entitlement_version' => ['required', 'integer', 'min:1'],
            'expires_at' => ['required', 'date', 'after:now'],
        ]);
        $result = $action->handle($request->user(), $tenant, $input);

        return response()->json(
            ['data' => $result['override'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function approveOverride(
        Request $request,
        string $override,
        ApproveTenantEntitlementOverride $action,
    ): JsonResponse {
        $input = $request->validate([
            'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]);

        return response()->json([
            'data' => $action->handle($request->user(), $override, $input['approval_evidence_checksum']),
        ]);
    }

    public function usage(Request $request, RecordTenantUsageEvent $action): JsonResponse
    {
        $input = $request->validate([
            'event_key' => ['required', 'string', 'min:16', 'max:180'],
            'feature_key' => ['required', 'string', 'max:120'],
            'meter_key' => ['required', 'string', 'max:120'],
            'quantity' => ['required', 'integer', 'min:1'],
            'source_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'window_starts_at' => ['required', 'date'],
            'window_ends_at' => ['required', 'date', 'after:window_starts_at'],
            'observed_at' => ['required', 'date', 'after_or_equal:window_starts_at', 'before_or_equal:window_ends_at'],
        ]);
        $result = $action->handle($request->user(), $input);

        return response()->json(
            ['data' => $result['event'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function requestControl(Request $request, RequestTenantFeatureControl $action): JsonResponse
    {
        $input = $request->validate([
            'request_key' => ['required', 'string', 'min:16', 'max:180'],
            'feature_key' => ['required', 'string', 'max:120'],
            'control_type' => ['required', Rule::in(['rollout', 'kill_switch'])],
            'desired_state' => ['required', Rule::in(['enabled', 'disabled'])],
            'allocation_basis_points' => ['required', 'integer', 'min:0', 'max:10000'],
            'cohort_rule_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'effective_at' => ['required', 'date'],
            'expires_at' => ['required', 'date', 'after:effective_at'],
        ]);
        $result = $action->handle($request->user(), $input);

        return response()->json(
            ['data' => $result['control'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function approveControl(
        Request $request,
        string $control,
        ApproveTenantFeatureControl $action,
    ): JsonResponse {
        $input = $request->validate([
            'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]);

        return response()->json([
            'data' => $action->handle($request->user(), $control, $input['approval_evidence_checksum']),
        ]);
    }

    public function reconcile(Request $request, RecordEntitlementReconciliation $action): JsonResponse
    {
        $input = $request->validate([
            'run_key' => ['required', 'string', 'min:16', 'max:180'],
            'source_system' => ['required', 'string', 'max:80'],
            'source_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'source_row_count' => ['required', 'integer', 'min:1'],
            'target_row_count' => ['required', 'integer', 'min:0'],
            'policy_count' => ['required', 'integer', 'min:0'],
            'override_count' => ['required', 'integer', 'min:0'],
            'usage_event_count' => ['required', 'integer', 'min:0'],
            'control_count' => ['required', 'integer', 'min:0'],
            'evaluation_count' => ['required', 'integer', 'min:0'],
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
