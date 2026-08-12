<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\PlatformOperations\Actions\ApproveOperationalRunbook;
use App\Domain\PlatformOperations\Actions\OpenPlatformIncident;
use App\Domain\PlatformOperations\Actions\RecordPlatformOperationsReconciliation;
use App\Domain\PlatformOperations\Actions\RecordQueueHealthSnapshot;
use App\Domain\PlatformOperations\Actions\RecordRestoreVerification;
use App\Domain\PlatformOperations\Actions\RecordServiceHealthSnapshot;
use App\Domain\PlatformOperations\Actions\RequestOperationalRunbook;
use App\Domain\PlatformOperations\Actions\TransitionPlatformIncident;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class PlatformOperationsController extends Controller
{
    public function serviceHealth(Request $request, RecordServiceHealthSnapshot $action): JsonResponse
    {
        $input = $request->validate([
            'observation_key' => ['required', 'string', 'min:16', 'max:180'],
            'service_key' => ['required', Rule::in(['web_application', 'core_api', 'background_jobs', 'realtime_gateway', 'object_storage'])],
            'region_key' => ['required', 'string', 'max:80'],
            'request_count' => ['required', 'integer', 'min:1'],
            'success_count' => ['required', 'integer', 'min:0'],
            'p95_latency_ms' => ['required', 'integer', 'min:0'],
            'source_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'window_starts_at' => ['required', 'date'],
            'window_ends_at' => ['required', 'date', 'after:window_starts_at'],
            'observed_at' => ['required', 'date', 'after_or_equal:window_starts_at'],
        ]);
        $result = $action->handle($request->user(), $input);

        return response()->json(
            ['data' => $result['snapshot'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function queueHealth(Request $request, RecordQueueHealthSnapshot $action): JsonResponse
    {
        $input = $request->validate([
            'observation_key' => ['required', 'string', 'min:16', 'max:180'],
            'queue_key' => ['required', Rule::in(['critical', 'default', 'reports', 'communications'])],
            'queue_depth' => ['required', 'integer', 'min:0'],
            'oldest_age_seconds' => ['required', 'integer', 'min:0'],
            'failed_count' => ['required', 'integer', 'min:0'],
            'dead_letter_count' => ['required', 'integer', 'min:0'],
            'worker_set_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'source_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'observed_at' => ['required', 'date'],
        ]);
        $result = $action->handle($request->user(), $input);

        return response()->json(
            ['data' => $result['snapshot'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function openIncident(Request $request, OpenPlatformIncident $action): JsonResponse
    {
        $input = $request->validate([
            'incident_key' => ['required', 'string', 'min:16', 'max:180'],
            'severity' => ['required', Rule::in(['sev1', 'sev2', 'sev3', 'sev4'])],
            'summary_code' => ['required', 'string', 'max:80'],
            'affected_capability_keys' => ['required', 'array', 'min:1', 'max:20'],
            'affected_capability_keys.*' => ['required', 'string', 'max:120', 'distinct'],
            'symptom_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'started_at' => ['required', 'date'],
        ]);
        $result = $action->handle($request->user(), $input);

        return response()->json(
            ['data' => $result['incident'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function transitionIncident(
        Request $request,
        string $incident,
        TransitionPlatformIncident $action,
    ): JsonResponse {
        $input = $request->validate([
            'event_key' => ['required', 'string', 'min:16', 'max:180'],
            'transition' => ['required', Rule::in(['acknowledge', 'mitigate', 'resolve'])],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'resolution_checksum' => ['nullable', 'regex:/^[a-f0-9]{64}$/'],
            'postmortem_due_at' => ['nullable', 'date', 'after:now'],
            'occurred_at' => ['required', 'date'],
        ]);
        $result = $action->handle($request->user(), $incident, $input);

        return response()->json([
            'data' => $result['incident'],
            'meta' => ['replayed' => $result['replayed']],
        ]);
    }

    public function requestRunbook(Request $request, RequestOperationalRunbook $action): JsonResponse
    {
        $input = $request->validate([
            'request_key' => ['required', 'string', 'min:16', 'max:180'],
            'action_type' => ['required', Rule::in(['queue_replay', 'webhook_replay', 'cache_purge', 'tenant_restore', 'maintenance_mode'])],
            'resource_reference' => ['required', 'string', 'min:8', 'max:256'],
            'reason_code' => ['required', Rule::in(['incident_response', 'provider_recovery', 'data_repair', 'capacity_recovery', 'planned_maintenance'])],
            'dry_run_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'rollback_plan_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'expires_at' => ['required', 'date', 'after:now'],
        ]);
        $result = $action->handle($request->user(), $input);

        return response()->json(
            ['data' => $result['request'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function approveRunbook(
        Request $request,
        string $runbookRequest,
        ApproveOperationalRunbook $action,
    ): JsonResponse {
        $input = $request->validate([
            'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]);

        return response()->json([
            'data' => $action->handle(
                $request->user(),
                $runbookRequest,
                $input['approval_evidence_checksum'],
            ),
        ]);
    }

    public function restoreVerification(Request $request, RecordRestoreVerification $action): JsonResponse
    {
        $input = $request->validate([
            'verification_key' => ['required', 'string', 'min:16', 'max:180'],
            'backup_reference' => ['required', 'string', 'min:8', 'max:256'],
            'restore_environment_reference' => ['required', 'string', 'min:8', 'max:256'],
            'source_row_count' => ['required', 'integer', 'min:1'],
            'restored_row_count' => ['required', 'integer', 'min:0'],
            'measured_rpo_seconds' => ['required', 'integer', 'min:0'],
            'measured_rto_seconds' => ['required', 'integer', 'min:1'],
            'control_totals_match' => ['required', 'boolean'],
            'executed_by_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'control_totals_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'restored_at' => ['required', 'date'],
            'verified_at' => ['required', 'date', 'after_or_equal:restored_at'],
        ]);
        $result = $action->handle($request->user(), $input);

        return response()->json(
            ['data' => $result['verification'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function reconcile(
        Request $request,
        RecordPlatformOperationsReconciliation $action,
    ): JsonResponse {
        $input = $request->validate([
            'run_key' => ['required', 'string', 'min:16', 'max:180'],
            'source_system' => ['required', 'string', 'max:80'],
            'source_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'source_row_count' => ['required', 'integer', 'min:1'],
            'target_row_count' => ['required', 'integer', 'min:0'],
            'service_snapshot_count' => ['required', 'integer', 'min:0'],
            'queue_snapshot_count' => ['required', 'integer', 'min:0'],
            'incident_count' => ['required', 'integer', 'min:0'],
            'incident_event_count' => ['required', 'integer', 'min:0'],
            'action_request_count' => ['required', 'integer', 'min:0'],
            'restore_verification_count' => ['required', 'integer', 'min:0'],
            'audit_receipt_count' => ['required', 'integer', 'min:0'],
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
