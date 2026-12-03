<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\Integrations\GovernedIntegrationOperations;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class IntegrationCenterController extends Controller
{
    public function catalog(Request $request, GovernedIntegrationOperations $operations): JsonResponse
    {
        return response()->json($operations->catalog($request->user(), $request->validate([
            'category' => ['nullable', Rule::in($this->categories())],
            'environment' => ['nullable', Rule::in(['sandbox', 'production'])],
            'status' => ['nullable', Rule::in(['pending_approval', 'active', 'superseded', 'disabled'])],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
        ])));
    }

    public function stageProfile(Request $request, GovernedIntegrationOperations $operations): JsonResponse
    {
        $result = $operations->stageProfile($request->user(), $request->validate([
            'profile_key' => ['required', 'string', 'min:16', 'max:180'],
            'provider_code' => ['required', Rule::in($this->providers())],
            'category' => ['required', Rule::in($this->categories())],
            'environment' => ['required', Rule::in(['sandbox', 'production'])],
            'version' => ['required', 'integer', 'min:1'],
            'capability_codes' => ['required', 'array', 'min:1', 'max:30'],
            'capability_codes.*' => ['required', 'regex:/^[a-z][a-z0-9_.-]{2,99}$/'],
            'endpoint_origin_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'configuration_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]));

        return response()->json(
            ['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function approveProfile(
        Request $request,
        string $profile,
        GovernedIntegrationOperations $operations,
    ): JsonResponse {
        return response()->json(['data' => $operations->approveProfile($request->user(), $profile, $request->validate([
            'configuration_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'active_from' => ['required', 'date'],
        ]))]);
    }

    public function rotateSecret(
        Request $request,
        string $profile,
        GovernedIntegrationOperations $operations,
    ): JsonResponse {
        return response()->json(['data' => $operations->rotateSecretReference($request->user(), $profile, $request->validate([
            'rotation_key' => ['required', 'string', 'min:16', 'max:180'],
            'secret_reference' => ['required', 'regex:/^(vault|kms|secretsmanager|keyvault|doppler):\/\/[a-zA-Z0-9._\/-]{8,160}$/'],
            'secret_fingerprint_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'version' => ['required', 'integer', 'min:1'],
            'requested_by_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'rotation_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'activated_at' => ['required', 'date'],
            'expires_at' => ['required', 'date', 'after:activated_at'],
        ]))], Response::HTTP_CREATED);
    }

    public function issueServiceAccount(Request $request, GovernedIntegrationOperations $operations): JsonResponse
    {
        $result = $operations->issueServiceAccount($request->user(), $request->validate([
            'account_key' => ['required', 'string', 'min:16', 'max:180'],
            'profile_id' => ['required', 'uuid'],
            'subject_reference_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'scope_codes' => ['required', 'array', 'min:1', 'max:20'],
            'scope_codes.*' => ['required', 'regex:/^[a-z][a-z0-9_.:-]{2,99}$/'],
            'credential_fingerprint_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'credential_secret_reference' => ['required', 'regex:/^(vault|kms|secretsmanager|keyvault|doppler):\/\/[a-zA-Z0-9._\/-]{8,160}$/'],
            'rate_limit_per_minute' => ['required', 'integer', 'min:1', 'max:10000'],
            'requested_by_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'issued_at' => ['required', 'date'],
            'expires_at' => ['required', 'date', 'after:issued_at'],
        ]));

        return response()->json(
            ['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function webhook(Request $request, GovernedIntegrationOperations $operations): JsonResponse
    {
        $result = $operations->ingestWebhook($request->user(), $request->validate([
            'profile_id' => ['required', 'uuid'],
            'provider_event_id' => ['required', 'string', 'min:8', 'max:180'],
            'event_type' => ['required', 'regex:/^[a-zA-Z][a-zA-Z0-9_.:-]{2,99}$/'],
            'payload_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'signature_fingerprint_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'signature_valid' => ['required', 'boolean'],
            'timestamp_fresh' => ['required', 'boolean'],
            'quarantine_reason_code' => ['nullable', 'regex:/^[a-z][a-z0-9_.-]{2,63}$/'],
            'provider_occurred_at' => ['required', 'date'],
        ]));

        return response()->json(
            ['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_ACCEPTED,
        );
    }

    public function releaseWebhook(
        Request $request,
        string $event,
        GovernedIntegrationOperations $operations,
    ): JsonResponse {
        return response()->json(['data' => $operations->releaseWebhook($request->user(), $event, $request->validate([
            'received_by_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'payload_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'release_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'released_at' => ['required', 'date'],
        ]))]);
    }

    public function delivery(Request $request, GovernedIntegrationOperations $operations): JsonResponse
    {
        $result = $operations->recordDeliveryAttempt($request->user(), $request->validate([
            'delivery_key' => ['required', 'string', 'min:16', 'max:180'],
            'profile_id' => ['required', 'uuid'],
            'subject_reference_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'operation_code' => ['required', 'regex:/^[a-z][a-z0-9_.:-]{2,99}$/'],
            'request_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'attempt_number' => ['required', 'integer', 'min:1', 'max:5'],
            'rate_limit_per_minute' => ['required', 'integer', 'min:1', 'max:10000'],
            'status' => ['required', Rule::in(['succeeded', 'failed', 'retry_scheduled', 'dead_lettered'])],
            'response_status_code' => ['nullable', 'integer', 'min:100', 'max:599'],
            'response_fingerprint_hash' => ['nullable', 'regex:/^[a-f0-9]{64}$/'],
            'failure_code' => ['nullable', 'regex:/^[a-z][a-z0-9_.:-]{2,79}$/'],
            'attempted_at' => ['required', 'date'],
            'next_retry_at' => ['nullable', 'date', 'after:attempted_at'],
        ]));

        return response()->json(
            ['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function health(Request $request, GovernedIntegrationOperations $operations): JsonResponse
    {
        $result = $operations->recordHealthCheck($request->user(), $request->validate([
            'probe_key' => ['required', 'string', 'min:16', 'max:180'],
            'profile_id' => ['required', 'uuid'],
            'probe_type' => ['required', Rule::in(['authentication', 'connectivity', 'capability', 'webhook_roundtrip'])],
            'result' => ['required', Rule::in(['healthy', 'degraded', 'unavailable'])],
            'latency_ms' => ['nullable', 'integer', 'min:0', 'max:120000'],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'checked_at' => ['required', 'date'],
            'expires_at' => ['required', 'date', 'after:checked_at'],
        ]));

        return response()->json(
            ['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function reconcile(Request $request, GovernedIntegrationOperations $operations): JsonResponse
    {
        $result = $operations->reconcile($request->user(), $request->validate([
            'run_key' => ['required', 'string', 'min:16', 'max:180'],
            'profile_count' => ['required', 'integer', 'min:0'],
            'active_profile_count' => ['required', 'integer', 'min:0'],
            'secret_reference_count' => ['required', 'integer', 'min:0'],
            'service_account_count' => ['required', 'integer', 'min:0'],
            'webhook_event_count' => ['required', 'integer', 'min:0'],
            'delivery_attempt_count' => ['required', 'integer', 'min:0'],
            'health_check_count' => ['required', 'integer', 'min:0'],
            'control_count' => ['required', 'integer', 'min:1', 'max:100'],
            'passed_control_count' => ['required', 'integer', 'min:0', 'max:100'],
            'blocking_item_count' => ['required', 'integer', 'min:0'],
            'profile_control_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'event_control_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'delivery_control_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'report_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'reconciled_at' => ['required', 'date'],
        ]));

        return response()->json(
            ['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    private function categories(): array
    {
        return ['payments', 'communications', 'learning', 'storage', 'identity', 'devices', 'analytics_ai', 'erp'];
    }

    private function providers(): array
    {
        return [
            'stripe', 'paypal', 'jazzcash', 'easypaisa', 'twocheckout',
            'zoom', 'google_meet', 'bigbluebutton', 'smtp', 'twilio', 'whatsapp', 'sendqon',
            'fcm', 'apns', 's3', 'r2', 'openai', 'power_bi', 'erpnext', 'odoo',
            'biometric', 'gps',
        ];
    }
}
