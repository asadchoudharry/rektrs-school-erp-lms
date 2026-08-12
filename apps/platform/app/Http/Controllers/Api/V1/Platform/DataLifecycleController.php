<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\DataLifecycle\Actions\ApproveTenantDataExport;
use App\Domain\DataLifecycle\Actions\ApproveTenantOffboarding;
use App\Domain\DataLifecycle\Actions\ApproveTenantRetentionPolicy;
use App\Domain\DataLifecycle\Actions\PlaceTenantLegalHold;
use App\Domain\DataLifecycle\Actions\RecordTenantDataLifecycleReconciliation;
use App\Domain\DataLifecycle\Actions\RecordTenantDestructionReceipt;
use App\Domain\DataLifecycle\Actions\ReleaseTenantLegalHold;
use App\Domain\DataLifecycle\Actions\RequestTenantDataExport;
use App\Domain\DataLifecycle\Actions\RequestTenantOffboarding;
use App\Domain\DataLifecycle\Actions\StageTenantRetentionPolicy;
use App\Domain\DataLifecycle\Actions\SubmitTenantDataSubjectRequest;
use App\Domain\DataLifecycle\Support\DataLifecyclePolicyCatalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class DataLifecycleController extends Controller
{
    public function stageRetention(Request $request, StageTenantRetentionPolicy $action): JsonResponse
    {
        $input = $request->validate([
            'expected_version' => ['required', 'integer', 'min:0'],
            'data_region' => ['required', Rule::in(DataLifecyclePolicyCatalog::DATA_REGIONS)],
            'retention_rules' => ['required', 'array', 'min:1', 'max:8'],
            'retention_rules.*' => ['required', 'integer', 'min:1', 'max:3650'],
            'effective_at' => ['nullable', 'date', 'after_or_equal:now'],
        ]);
        $result = $action->handle($request->user(), $input);

        return response()->json(
            ['data' => $result['policy'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function approveRetention(
        Request $request,
        string $policy,
        ApproveTenantRetentionPolicy $action,
    ): JsonResponse {
        $input = $request->validate([
            'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]);

        return response()->json([
            'data' => $action->handle($request->user(), $policy, $input['approval_evidence_checksum']),
        ]);
    }

    public function placeLegalHold(Request $request, PlaceTenantLegalHold $action): JsonResponse
    {
        $input = $request->validate([
            'hold_key' => ['required', 'string', 'min:16', 'max:180'],
            'scope_type' => ['required', Rule::in(['tenant', 'person', 'household', 'finance_document', 'learning_artifact'])],
            'record_reference' => ['required', 'string', 'min:8', 'max:256'],
            'reason_code' => ['required', Rule::in(['litigation', 'regulatory', 'safeguarding', 'financial_dispute', 'investigation'])],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'placed_at' => ['required', 'date'],
            'expires_at' => ['nullable', 'date', 'after:placed_at'],
        ]);
        $result = $action->handle($request->user(), $input);

        return response()->json(
            ['data' => $result['hold'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function releaseLegalHold(
        Request $request,
        string $hold,
        ReleaseTenantLegalHold $action,
    ): JsonResponse {
        $input = $request->validate([
            'release_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]);

        return response()->json([
            'data' => $action->handle($request->user(), $hold, $input['release_evidence_checksum']),
        ]);
    }

    public function subjectRequest(Request $request, SubmitTenantDataSubjectRequest $action): JsonResponse
    {
        $input = $request->validate([
            'request_key' => ['required', 'string', 'min:16', 'max:180'],
            'request_type' => ['required', Rule::in(DataLifecyclePolicyCatalog::REQUEST_TYPES)],
            'jurisdiction' => ['required', Rule::in(DataLifecyclePolicyCatalog::JURISDICTIONS)],
            'subject_reference' => ['required', 'string', 'min:8', 'max:256'],
            'verification_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'received_at' => ['required', 'date'],
            'due_at' => ['required', 'date', 'after:received_at'],
        ]);
        $result = $action->handle($request->user(), $input);

        return response()->json(
            ['data' => $result['request'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function requestExport(Request $request, RequestTenantDataExport $action): JsonResponse
    {
        $input = $request->validate([
            'export_key' => ['required', 'string', 'min:16', 'max:180'],
            'data_subject_request_id' => ['nullable', 'uuid'],
            'purpose_code' => ['required', Rule::in(['subject_access', 'portability', 'tenant_archive', 'offboarding_final'])],
            'legal_basis_code' => ['required', Rule::in(['contract', 'legal_obligation', 'consent', 'legitimate_interest'])],
            'dataset_scopes' => ['required', 'array', 'min:1', 'max:8'],
            'dataset_scopes.*' => ['required', Rule::in(DataLifecyclePolicyCatalog::DATASETS), 'distinct'],
            'format' => ['required', Rule::in(['jsonl', 'csv', 'pdf_a', 'zip'])],
            'expires_at' => ['required', 'date', 'after:now'],
        ]);
        $result = $action->handle($request->user(), $input);

        return response()->json(
            ['data' => $result['export'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function approveExport(
        Request $request,
        string $export,
        ApproveTenantDataExport $action,
    ): JsonResponse {
        $input = $request->validate([
            'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]);

        return response()->json([
            'data' => $action->handle($request->user(), $export, $input['approval_evidence_checksum']),
        ]);
    }

    public function requestOffboarding(Request $request, RequestTenantOffboarding $action): JsonResponse
    {
        $input = $request->validate([
            'request_key' => ['required', 'string', 'min:16', 'max:180'],
            'reason_code' => ['required', Rule::in(['contract_ended', 'tenant_requested', 'migration_complete', 'non_payment', 'policy_breach'])],
            'expected_tenant_version' => ['required', 'integer', 'min:1'],
            'retention_policy_version' => ['required', 'integer', 'min:1'],
            'final_export_id' => ['nullable', 'uuid'],
            'inventory_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'rollback_plan_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'key_destruction_plan_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'requested_for' => ['required', 'date', 'after:now'],
        ]);
        $result = $action->handle($request->user(), $input);

        return response()->json(
            ['data' => $result['request'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function approveOffboarding(
        Request $request,
        string $offboardingRequest,
        ApproveTenantOffboarding $action,
    ): JsonResponse {
        $input = $request->validate([
            'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]);

        return response()->json([
            'data' => $action->handle(
                $request->user(),
                $offboardingRequest,
                $input['approval_evidence_checksum'],
            ),
        ]);
    }

    public function destructionReceipt(
        Request $request,
        RecordTenantDestructionReceipt $action,
    ): JsonResponse {
        $input = $request->validate([
            'receipt_key' => ['required', 'string', 'min:16', 'max:180'],
            'offboarding_request_id' => ['required', 'uuid'],
            'provider_reference' => ['required', 'string', 'min:8', 'max:256'],
            'expected_key_count' => ['required', 'integer', 'min:1'],
            'destroyed_key_count' => ['required', 'integer', 'min:0'],
            'expected_object_count' => ['required', 'integer', 'min:0'],
            'destroyed_object_count' => ['required', 'integer', 'min:0'],
            'expected_record_count' => ['required', 'integer', 'min:0'],
            'destroyed_record_count' => ['required', 'integer', 'min:0'],
            'executed_by_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'provider_attestation_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'control_totals_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'destroyed_at' => ['required', 'date'],
            'verified_at' => ['required', 'date', 'after_or_equal:destroyed_at'],
        ]);
        $result = $action->handle($request->user(), $input);

        return response()->json(
            ['data' => $result['receipt'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function reconcile(
        Request $request,
        RecordTenantDataLifecycleReconciliation $action,
    ): JsonResponse {
        $input = $request->validate([
            'run_key' => ['required', 'string', 'min:16', 'max:180'],
            'source_system' => ['required', 'string', 'max:80'],
            'source_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'source_row_count' => ['required', 'integer', 'min:1'],
            'target_row_count' => ['required', 'integer', 'min:0'],
            'retention_policy_count' => ['required', 'integer', 'min:0'],
            'legal_hold_count' => ['required', 'integer', 'min:0'],
            'subject_request_count' => ['required', 'integer', 'min:0'],
            'export_job_count' => ['required', 'integer', 'min:0'],
            'offboarding_request_count' => ['required', 'integer', 'min:0'],
            'destruction_receipt_count' => ['required', 'integer', 'min:0'],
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
