<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\DataQuality\GovernedDataQualityOperations;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class DataQualityCenterController extends Controller
{
    public function catalog(Request $request, GovernedDataQualityOperations $operations): JsonResponse
    {
        return response()->json($operations->catalog($request->user(), $request->validate([
            'domain_code' => ['nullable', 'regex:/^[a-z][a-z0-9_.-]{2,63}$/'],
            'dataset_code' => ['nullable', 'regex:/^[A-Z][A-Z0-9_.-]{2,79}$/'],
            'status' => ['nullable', Rule::in(['running', 'profiled', 'blocked', 'reconciled'])],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
        ])));
    }

    public function createContract(Request $request, GovernedDataQualityOperations $operations): JsonResponse
    {
        $result = $operations->createContract($request->user(), $request->validate([
            'contract_key' => ['required', 'string', 'min:16', 'max:180'],
            'domain_code' => ['required', 'regex:/^[a-z][a-z0-9_.-]{2,63}$/'],
            'dataset_code' => ['required', 'regex:/^[A-Z][A-Z0-9_.-]{2,79}$/'],
            'version' => ['required', 'integer', 'min:1'],
            'schema_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'mapping_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'effective_from' => ['nullable', 'date'],
        ]));

        return response()->json(['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function approveContract(Request $request, string $contract, GovernedDataQualityOperations $operations): JsonResponse
    {
        return response()->json(['data' => $operations->approveContract($request->user(), $contract, $request->validate([
            'schema_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'mapping_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]))]);
    }

    public function createRule(Request $request, string $contract, GovernedDataQualityOperations $operations): JsonResponse
    {
        $result = $operations->createRule($request->user(), $contract, $request->validate([
            'rule_code' => ['required', 'regex:/^[A-Z][A-Z0-9_.-]{2,79}$/'],
            'rule_type' => ['required', Rule::in(['required', 'unique', 'format', 'reference', 'range', 'balance', 'sequence'])],
            'severity' => ['required', Rule::in(['info', 'warning', 'error', 'critical'])],
            'rule_definition' => ['required', 'array', 'min:1', 'max:40'],
            'rule_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'blocking' => ['required', 'boolean'],
        ]));

        return response()->json(['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function startRun(Request $request, GovernedDataQualityOperations $operations): JsonResponse
    {
        $result = $operations->startRun($request->user(), $request->validate([
            'run_key' => ['required', 'string', 'min:16', 'max:180'],
            'contract_id' => ['required', 'uuid'],
            'source_system' => ['required', 'string', 'min:2', 'max:80'],
            'schema_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'source_snapshot_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'profiled_row_count' => ['required', 'integer', 'min:1'],
            'expected_rule_count' => ['required', 'integer', 'min:1', 'max:500'],
            'started_at' => ['required', 'date'],
        ]));

        return response()->json(['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function recordResult(Request $request, string $run, GovernedDataQualityOperations $operations): JsonResponse
    {
        $result = $operations->recordRuleResult($request->user(), $run, $request->validate([
            'rule_id' => ['required', 'uuid'],
            'evaluated_row_count' => ['required', 'integer', 'min:0'],
            'passed_row_count' => ['required', 'integer', 'min:0'],
            'failed_row_count' => ['required', 'integer', 'min:0'],
            'failure_sample_checksum' => ['nullable', 'regex:/^[a-f0-9]{64}$/'],
            'result_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'observed_at' => ['required', 'date'],
        ]));

        return response()->json(['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function triageException(Request $request, string $exception, GovernedDataQualityOperations $operations): JsonResponse
    {
        return response()->json(['data' => $operations->triageException($request->user(), $exception, $request->validate([
            'steward_reference' => ['required', 'string', 'min:8', 'max:180'],
            'disposition_code' => ['required', Rule::in(['correct_source', 'merge_candidate', 'accept_with_evidence', 'escalate_owner'])],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'triage_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]))]);
    }

    public function decideDuplicate(Request $request, string $cluster, GovernedDataQualityOperations $operations): JsonResponse
    {
        return response()->json(['data' => $operations->decideDuplicateCluster($request->user(), $cluster, $request->validate([
            'decision' => ['required', Rule::in(['merge', 'keep_separate'])],
            'survivor_reference_hash' => ['nullable', 'regex:/^[a-f0-9]{64}$/', 'required_if:decision,merge'],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'decision_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]))]);
    }

    public function createRemediation(Request $request, GovernedDataQualityOperations $operations): JsonResponse
    {
        $result = $operations->createRemediationPlan($request->user(), $request->validate([
            'plan_key' => ['required', 'string', 'min:16', 'max:180'],
            'domain_code' => ['required', 'regex:/^[a-z][a-z0-9_.-]{2,63}$/'],
            'exception_count' => ['required', 'integer', 'min:1'],
            'expected_action_count' => ['required', 'integer', 'min:1', 'max:100'],
            'preview_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'rollback_checkpoint_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'expires_at' => ['required', 'date', 'after:now'],
        ]));

        return response()->json(['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function approveRemediation(Request $request, string $plan, GovernedDataQualityOperations $operations): JsonResponse
    {
        return response()->json(['data' => $operations->approveRemediationPlan($request->user(), $plan, $request->validate([
            'preview_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'rollback_checkpoint_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]))]);
    }

    public function recordRemediationAction(Request $request, string $plan, GovernedDataQualityOperations $operations): JsonResponse
    {
        $result = $operations->recordRemediationAction($request->user(), $plan, $request->validate([
            'sequence' => ['required', 'integer', 'min:1', 'max:100'],
            'affected_row_count' => ['required', 'integer', 'min:0'],
            'before_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'after_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/', 'different:before_checksum'],
            'execution_receipt_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'executed_at' => ['required', 'date'],
        ]));

        return response()->json(['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function reconcile(Request $request, GovernedDataQualityOperations $operations): JsonResponse
    {
        $result = $operations->reconcile($request->user(), $request->validate([
            'reconciliation_key' => ['required', 'string', 'min:16', 'max:180'],
            'contract_count' => ['required', 'integer', 'min:0'],
            'rule_count' => ['required', 'integer', 'min:0'],
            'run_count' => ['required', 'integer', 'min:0'],
            'exception_count' => ['required', 'integer', 'min:0'],
            'duplicate_cluster_count' => ['required', 'integer', 'min:0'],
            'remediation_action_count' => ['required', 'integer', 'min:0'],
            'control_count' => ['required', 'integer', 'min:1', 'max:100'],
            'passed_control_count' => ['required', 'integer', 'min:0', 'max:100'],
            'blocking_item_count' => ['required', 'integer', 'min:0'],
            'identity_control_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'relationship_control_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'money_control_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'report_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'reconciled_at' => ['required', 'date'],
        ]));

        return response()->json(['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }
}
