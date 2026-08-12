<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\Configuration\GovernedConfigurationOperations;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class ConfigurationCenterController extends Controller
{
    public function catalog(Request $request, GovernedConfigurationOperations $operations): JsonResponse
    {
        return response()->json($operations->catalog($request->user(), $request->validate([
            'domain_code' => ['nullable', 'regex:/^[a-z][a-z0-9_.-]{2,63}$/'],
            'scope_type' => ['nullable', Rule::in($this->scopes())],
            'status' => ['nullable', Rule::in(['draft', 'active', 'archived'])],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
        ])));
    }

    public function createSet(Request $request, GovernedConfigurationOperations $operations): JsonResponse
    {
        $result = $operations->createSet($request->user(), $request->validate([
            'set_key' => ['required', 'string', 'min:16', 'max:180'],
            'domain_code' => ['required', 'regex:/^[a-z][a-z0-9_.-]{2,63}$/'],
            'scope_type' => ['required', Rule::in($this->scopes())],
            'scope_id' => ['nullable', 'uuid'],
            'schema_version' => ['required', 'regex:/^[0-9]+\.[0-9]+\.[0-9]+$/'],
            'schema_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]));

        return response()->json(['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function stageVersion(Request $request, string $set, GovernedConfigurationOperations $operations): JsonResponse
    {
        $result = $operations->stageVersion($request->user(), $set, $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'configuration' => ['required', 'array', 'min:1', 'max:200'],
            'configuration_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'schema_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'effective_from' => ['nullable', 'date'],
            'effective_until' => ['nullable', 'date', 'after:effective_from'],
        ]));

        return response()->json(['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function previewImpact(Request $request, string $version, GovernedConfigurationOperations $operations): JsonResponse
    {
        return response()->json(['data' => $operations->previewImpact($request->user(), $version, $request->validate([
            'configuration_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'impact_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'affected_record_count' => ['required', 'integer', 'min:0'],
            'blocking_item_count' => ['required', 'integer', 'min:0'],
        ]))]);
    }

    public function approveVersion(Request $request, string $version, GovernedConfigurationOperations $operations): JsonResponse
    {
        return response()->json(['data' => $operations->approveVersion($request->user(), $version, $request->validate([
            'impact_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]))]);
    }

    public function publishVersion(Request $request, string $version, GovernedConfigurationOperations $operations): JsonResponse
    {
        return response()->json(['data' => $operations->publishVersion($request->user(), $version, $request->validate([
            'configuration_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'publication_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'published_at' => ['required', 'date'],
        ]))]);
    }

    public function referenceValue(Request $request, string $catalog, GovernedConfigurationOperations $operations): JsonResponse
    {
        $result = $operations->upsertReferenceValue($request->user(), $catalog, $request->validate([
            'value_code' => ['required', 'regex:/^[A-Z0-9][A-Z0-9_.-]{1,79}$/'],
            'localized_labels' => ['required', 'array', 'min:1', 'max:12'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:100000'],
            'selectable' => ['required', 'boolean'],
            'value_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'effective_from' => ['required', 'date'],
            'effective_until' => ['nullable', 'date', 'after:effective_from'],
        ]));

        return response()->json(['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function allocateNumber(Request $request, string $sequence, GovernedConfigurationOperations $operations): JsonResponse
    {
        $result = $operations->allocateNumber($request->user(), $sequence, $request->validate([
            'allocation_key' => ['required', 'string', 'min:16', 'max:180'],
            'aggregate_id' => ['required', 'uuid'],
            'period_key' => ['required', 'regex:/^[0-9A-Z_.-]{4,24}$/'],
            'expected_version' => ['required', 'integer', 'min:1'],
            'allocation_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'allocated_at' => ['required', 'date'],
        ]));

        return response()->json(['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function drift(Request $request, GovernedConfigurationOperations $operations): JsonResponse
    {
        $result = $operations->recordDrift($request->user(), $request->validate([
            'probe_key' => ['required', 'string', 'min:16', 'max:180'],
            'configuration_version_id' => ['required', 'uuid'],
            'environment' => ['required', Rule::in(['sandbox', 'production'])],
            'expected_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'observed_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'observed_at' => ['required', 'date'],
            'expires_at' => ['required', 'date', 'after:observed_at'],
        ]));

        return response()->json(['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function reconcile(Request $request, GovernedConfigurationOperations $operations): JsonResponse
    {
        $result = $operations->reconcile($request->user(), $request->validate([
            'run_key' => ['required', 'string', 'min:16', 'max:180'],
            'configuration_set_count' => ['required', 'integer', 'min:0'],
            'published_version_count' => ['required', 'integer', 'min:0'],
            'reference_value_count' => ['required', 'integer', 'min:0'],
            'sequence_count' => ['required', 'integer', 'min:0'],
            'allocation_count' => ['required', 'integer', 'min:0'],
            'drift_receipt_count' => ['required', 'integer', 'min:0'],
            'control_count' => ['required', 'integer', 'min:1', 'max:100'],
            'passed_control_count' => ['required', 'integer', 'min:0', 'max:100'],
            'blocking_item_count' => ['required', 'integer', 'min:0'],
            'configuration_control_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'reference_control_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'sequence_control_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'report_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'reconciled_at' => ['required', 'date'],
        ]));

        return response()->json(['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    private function scopes(): array
    {
        return ['tenant', 'institution', 'campus', 'academic_session', 'role'];
    }
}
