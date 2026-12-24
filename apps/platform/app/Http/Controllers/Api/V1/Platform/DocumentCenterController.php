<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\Documents\DigitalIdPdfRenderer;
use App\Domain\Documents\GovernedDocumentOperations;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class DocumentCenterController extends Controller
{
    public function stageTemplate(Request $request, GovernedDocumentOperations $operations): JsonResponse
    {
        $result = $operations->stageTemplate($request->user(), $request->validate([
            'template_key' => ['required', 'string', 'min:16', 'max:180'],
            'version' => ['required', 'integer', 'min:1'],
            'document_type' => ['required', Rule::in(['fee_receipt', 'student_id', 'staff_id', 'result_card', 'certificate', 'admission_letter', 'ledger', 'attendance_report', 'custom_report'])],
            'locale' => ['required', Rule::in(['en', 'ur', 'ar', 'en-PK', 'ar-SA'])],
            'page_profile' => ['required', Rule::in(['a4_portrait', 'a4_landscape', 'letter', 'thermal_80mm', 'label'])],
            'allowed_formats' => ['required', 'array', 'min:1', 'max:5'],
            'allowed_formats.*' => ['required', Rule::in(['pdf', 'xlsx', 'csv', 'thermal_80mm', 'zpl']), 'distinct'],
            'required_fields' => ['required', 'array', 'min:1', 'max:120'],
            'required_fields.*' => ['required', 'string', 'max:80', 'distinct'],
            'layout_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'digital_id_artwork' => ['sometimes', 'required', Rule::in(DigitalIdPdfRenderer::ARTWORK)],
            'policy_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]));

        return response()->json(
            ['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function approveTemplate(
        Request $request,
        string $template,
        GovernedDocumentOperations $operations,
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

    public function snapshot(Request $request, GovernedDocumentOperations $operations): JsonResponse
    {
        $result = $operations->captureSnapshot($request->user(), $request->validate([
            'snapshot_key' => ['required', 'string', 'min:16', 'max:180'],
            'domain' => ['required', Rule::in(['students', 'finance', 'attendance', 'exams', 'lms', 'hr', 'inventory', 'accreditation'])],
            'purpose' => ['required', 'string', 'min:3', 'max:80'],
            'data_classification' => ['required', Rule::in(['internal', 'confidential', 'restricted'])],
            'subject_scope_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'query_signature' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'source_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'snapshot_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'source_record_count' => ['required', 'integer', 'min:1'],
            'frozen_record_count' => ['required', 'integer', 'min:1'],
            'captured_at' => ['required', 'date'],
            'expires_at' => ['required', 'date', 'after:captured_at'],
        ]));

        return response()->json(
            ['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function queueRender(Request $request, GovernedDocumentOperations $operations): JsonResponse
    {
        $result = $operations->queueRender($request->user(), $request->validate([
            'render_key' => ['required', 'string', 'min:16', 'max:180'],
            'template_id' => ['required', 'uuid'],
            'snapshot_id' => ['required', 'uuid'],
            'output_format' => ['required', Rule::in(['pdf', 'xlsx', 'csv', 'thermal_80mm', 'zpl'])],
            'watermark_policy' => ['required', Rule::in(['none', 'draft', 'confidential', 'copy', 'revoked'])],
            'redaction_policy' => ['required', Rule::in(['none', 'role_default', 'guardian_safe', 'public_verification'])],
            'render_input_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'expires_at' => ['required', 'date', 'after:now'],
        ]));

        return response()->json(
            ['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function artifact(
        Request $request,
        string $render,
        GovernedDocumentOperations $operations,
    ): JsonResponse {
        $result = $operations->recordArtifact($request->user(), $render, $request->validate([
            'artifact_key' => ['required', 'string', 'min:16', 'max:180'],
            'object_key_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'content_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'verification_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'media_type' => ['required', Rule::in(['application/pdf', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'text/csv', 'application/vnd.school.thermal', 'application/vnd.zebra-zpl'])],
            'byte_size' => ['required', 'integer', 'min:1', 'max:1073741824'],
            'page_count' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'row_count' => ['nullable', 'integer', 'min:1'],
            'rendered_at' => ['required', 'date'],
            'expires_at' => ['required', 'date', 'after:rendered_at'],
        ]));

        return response()->json(
            ['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function approveRelease(
        Request $request,
        string $artifact,
        GovernedDocumentOperations $operations,
    ): JsonResponse {
        $input = $request->validate([
            'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]);

        return response()->json([
            'data' => $operations->approveRelease(
                $request->user(),
                $artifact,
                $input['approval_evidence_checksum'],
            ),
        ]);
    }

    public function delivery(
        Request $request,
        string $artifact,
        GovernedDocumentOperations $operations,
    ): JsonResponse {
        $result = $operations->recordDelivery($request->user(), $artifact, $request->validate([
            'delivery_key' => ['required', 'string', 'min:16', 'max:180'],
            'channel' => ['required', Rule::in(['secure_download', 'portal', 'email', 'thermal_printer', 'network_printer'])],
            'destination_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'provider_receipt_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'copy_count' => ['required', 'integer', 'min:1', 'max:20'],
            'delivered_at' => ['required', 'date'],
        ]));

        return response()->json(
            ['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function revoke(
        Request $request,
        string $artifact,
        GovernedDocumentOperations $operations,
    ): JsonResponse {
        return response()->json([
            'data' => $operations->revokeArtifact($request->user(), $artifact, $request->validate([
                'revocation_key' => ['required', 'string', 'min:16', 'max:180'],
                'reason_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
                'requested_by_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
                'verified_by_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
                'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
                'revoked_at' => ['required', 'date'],
            ])),
        ], Response::HTTP_CREATED);
    }

    public function reconcile(Request $request, GovernedDocumentOperations $operations): JsonResponse
    {
        $result = $operations->reconcile($request->user(), $request->validate([
            'run_key' => ['required', 'string', 'min:16', 'max:180'],
            'snapshot_record_count' => ['required', 'integer', 'min:1'],
            'rendered_record_count' => ['required', 'integer', 'min:1'],
            'artifact_count' => ['required', 'integer', 'min:0'],
            'released_artifact_count' => ['required', 'integer', 'min:0'],
            'delivery_receipt_count' => ['required', 'integer', 'min:0'],
            'revoked_artifact_count' => ['required', 'integer', 'min:0'],
            'control_count' => ['required', 'integer', 'min:1', 'max:200'],
            'passed_control_count' => ['required', 'integer', 'min:0', 'max:200'],
            'blocking_item_count' => ['required', 'integer', 'min:0'],
            'snapshot_control_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'artifact_control_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'delivery_control_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'report_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'reconciled_at' => ['required', 'date'],
        ]));

        return response()->json(
            ['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }
}
