<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\Imports\GovernedImportOperations;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class ImportCenterController extends Controller
{
    public function stageTemplate(Request $request, GovernedImportOperations $operations): JsonResponse
    {
        $result = $operations->stageTemplate($request->user(), $request->validate([
            'template_key' => ['required', 'string', 'min:16', 'max:180'],
            'version' => ['required', 'integer', 'min:1'],
            'domain' => ['required', Rule::in(['students', 'households', 'fees', 'attendance', 'exams', 'staff', 'inventory', 'lms'])],
            'required_columns' => ['required', 'array', 'min:1', 'max:120'],
            'required_columns.*' => ['required', 'string', 'max:80', 'distinct'],
            'foreign_key_rules' => ['required', 'array', 'max:80'],
            'schema_signature' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]));

        return response()->json(
            ['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function approveTemplate(
        Request $request,
        string $template,
        GovernedImportOperations $operations,
    ): JsonResponse {
        $input = $request->validate([
            'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]);

        return response()->json([
            'data' => $operations->approveTemplate(
                $request->user(),
                $template,
                $input['approval_evidence_checksum'],
            ),
        ]);
    }

    public function createBatch(Request $request, GovernedImportOperations $operations): JsonResponse
    {
        $result = $operations->createBatch($request->user(), $request->validate([
            'batch_key' => ['required', 'string', 'min:16', 'max:180'],
            'template_id' => ['required', 'uuid'],
            'source_system' => ['required', Rule::in(['smart_school_7_2', 'csv', 'xlsx', 'api'])],
            'source_fingerprint' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'source_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'mapping_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'source_row_count' => ['required', 'integer', 'min:1'],
            'chunk_size' => ['required', 'integer', 'min:100', 'max:5000'],
        ]));

        return response()->json(
            ['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function validateBatch(
        Request $request,
        string $batch,
        GovernedImportOperations $operations,
    ): JsonResponse {
        $result = $operations->recordValidation($request->user(), $batch, $request->validate([
            'validation_key' => ['required', 'string', 'min:16', 'max:180'],
            'valid_row_count' => ['required', 'integer', 'min:0'],
            'invalid_row_count' => ['required', 'integer', 'min:0'],
            'duplicate_row_count' => ['required', 'integer', 'min:0'],
            'orphan_row_count' => ['required', 'integer', 'min:0'],
            'blocking_item_count' => ['required', 'integer', 'min:0'],
            'schema_signature' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'report_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'error_artifact_checksum' => ['nullable', 'regex:/^[a-f0-9]{64}$/'],
            'validated_at' => ['required', 'date'],
        ]));

        return response()->json(
            ['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function approveBatch(
        Request $request,
        string $batch,
        GovernedImportOperations $operations,
    ): JsonResponse {
        return response()->json([
            'data' => $operations->approveBatch($request->user(), $batch, $request->validate([
                'validation_report_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
                'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            ])),
        ]);
    }

    public function recordChunk(
        Request $request,
        string $batch,
        GovernedImportOperations $operations,
    ): JsonResponse {
        $result = $operations->recordChunk($request->user(), $batch, $request->validate([
            'chunk_key' => ['required', 'string', 'min:16', 'max:180'],
            'ordinal' => ['required', 'integer', 'min:1'],
            'source_row_count' => ['required', 'integer', 'min:1', 'max:5000'],
            'target_row_count' => ['required', 'integer', 'min:0', 'max:5000'],
            'rejected_row_count' => ['required', 'integer', 'min:0', 'max:5000'],
            'source_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'target_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'checkpoint_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'executed_at' => ['required', 'date'],
        ]));

        return response()->json(
            ['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function rollback(
        Request $request,
        string $batch,
        GovernedImportOperations $operations,
    ): JsonResponse {
        return response()->json([
            'data' => $operations->recordRollback($request->user(), $batch, $request->validate([
                'rollback_key' => ['required', 'string', 'min:16', 'max:180'],
                'expected_record_count' => ['required', 'integer', 'min:1'],
                'reverted_record_count' => ['required', 'integer', 'min:0'],
                'pre_rollback_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
                'post_rollback_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
                'executed_by_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
                'verified_by_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
                'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
                'rolled_back_at' => ['required', 'date'],
                'verified_at' => ['required', 'date', 'after_or_equal:rolled_back_at'],
            ])),
        ], Response::HTTP_CREATED);
    }

    public function reconcile(
        Request $request,
        string $batch,
        GovernedImportOperations $operations,
    ): JsonResponse {
        $result = $operations->reconcile($request->user(), $batch, $request->validate([
            'run_key' => ['required', 'string', 'min:16', 'max:180'],
            'source_row_count' => ['required', 'integer', 'min:1'],
            'target_row_count' => ['required', 'integer', 'min:0'],
            'rejected_row_count' => ['required', 'integer', 'min:0'],
            'control_count' => ['required', 'integer', 'min:1', 'max:200'],
            'passed_control_count' => ['required', 'integer', 'min:0', 'max:200'],
            'blocking_item_count' => ['required', 'integer', 'min:0'],
            'relationship_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'money_control_checksum' => ['nullable', 'regex:/^[a-f0-9]{64}$/'],
            'report_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'rollback_checkpoint_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'reconciled_at' => ['required', 'date'],
        ]));

        return response()->json(
            ['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }
}
