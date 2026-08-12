<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\PlatformSecurity\Actions\ApproveEncryptionKeyRotation;
use App\Domain\PlatformSecurity\Actions\ApproveSecurityPolicyVersion;
use App\Domain\PlatformSecurity\Actions\DecidePrivacyRightsRequest;
use App\Domain\PlatformSecurity\Actions\OpenSecurityFinding;
use App\Domain\PlatformSecurity\Actions\RecordComplianceAttestation;
use App\Domain\PlatformSecurity\Actions\RecordPlatformSecurityReconciliation;
use App\Domain\PlatformSecurity\Actions\RecordVendorSecurityAssessment;
use App\Domain\PlatformSecurity\Actions\RegisterPrivacyRightsRequest;
use App\Domain\PlatformSecurity\Actions\RequestEncryptionKeyRotation;
use App\Domain\PlatformSecurity\Actions\StageSecurityPolicyVersion;
use App\Domain\PlatformSecurity\Actions\TransitionSecurityFinding;
use App\Domain\PlatformSecurity\Support\SecurityPolicyCatalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class PlatformSecurityController extends Controller
{
    public function stagePolicy(Request $request, StageSecurityPolicyVersion $action): JsonResponse
    {
        $input = $request->validate([
            'policy_key' => ['required', 'string', 'min:8', 'max:180'],
            'version' => ['required', 'integer', 'min:1'],
            'classification_catalog_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'retention_schedule_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'transfer_rules_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'minor_safety_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'effective_at' => ['nullable', 'date', 'after:now'],
        ]);
        $result = $action->handle($request->user(), $input);

        return response()->json(
            ['data' => $result['version'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function approvePolicy(
        Request $request,
        string $policyVersion,
        ApproveSecurityPolicyVersion $action,
    ): JsonResponse {
        $input = $request->validate([
            'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]);

        return response()->json([
            'data' => $action->handle($request->user(), $policyVersion, $input['approval_evidence_checksum']),
        ]);
    }

    public function registerRightsRequest(
        Request $request,
        RegisterPrivacyRightsRequest $action,
    ): JsonResponse {
        $input = $request->validate([
            'request_key' => ['required', 'string', 'min:16', 'max:180'],
            'subject_reference' => ['required', 'string', 'min:8', 'max:256'],
            'request_type' => ['required', Rule::in(SecurityPolicyCatalog::RIGHTS_REQUEST_TYPES)],
            'jurisdiction' => ['required', Rule::in(['GDPR', 'UK_GDPR', 'CCPA', 'PDPL_SA', 'PDPA_PK'])],
            'lawful_basis_code' => ['required', 'string', 'max:64'],
            'identity_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'scope_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'received_at' => ['required', 'date'],
        ]);
        $result = $action->handle($request->user(), $input);

        return response()->json(
            ['data' => $result['request'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function decideRightsRequest(
        Request $request,
        string $rightsRequest,
        DecidePrivacyRightsRequest $action,
    ): JsonResponse {
        $input = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'decision_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]);

        return response()->json([
            'data' => $action->handle($request->user(), $rightsRequest, $input),
        ]);
    }

    public function requestKeyRotation(
        Request $request,
        RequestEncryptionKeyRotation $action,
    ): JsonResponse {
        $input = $request->validate([
            'request_key' => ['required', 'string', 'min:16', 'max:180'],
            'key_reference' => ['required', 'string', 'min:8', 'max:256'],
            'scope_code' => ['required', Rule::in(SecurityPolicyCatalog::KEY_SCOPES)],
            'current_version_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'target_version_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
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

    public function approveKeyRotation(
        Request $request,
        string $keyRotation,
        ApproveEncryptionKeyRotation $action,
    ): JsonResponse {
        $input = $request->validate([
            'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]);

        return response()->json([
            'data' => $action->handle($request->user(), $keyRotation, $input['approval_evidence_checksum']),
        ]);
    }

    public function recordVendorAssessment(
        Request $request,
        RecordVendorSecurityAssessment $action,
    ): JsonResponse {
        $input = $request->validate([
            'assessment_key' => ['required', 'string', 'min:16', 'max:180'],
            'vendor_reference' => ['required', 'string', 'min:8', 'max:256'],
            'service_category' => ['required', 'string', 'max:64'],
            'data_access_level' => ['required', Rule::in(['none', 'metadata', 'pseudonymous', 'restricted'])],
            'processing_region' => ['required', 'string', 'max:32'],
            'assurance_frameworks' => ['required', 'array', 'min:1', 'max:12'],
            'assurance_frameworks.*' => ['required', 'string', 'max:64', 'distinct'],
            'critical_finding_count' => ['required', 'integer', 'min:0'],
            'high_finding_count' => ['required', 'integer', 'min:0'],
            'medium_finding_count' => ['required', 'integer', 'min:0'],
            'subprocessor_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'dpa_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'assessed_at' => ['required', 'date'],
            'expires_at' => ['required', 'date', 'after:assessed_at'],
        ]);
        $result = $action->handle($request->user(), $input);

        return response()->json(
            ['data' => $result['assessment'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function openFinding(Request $request, OpenSecurityFinding $action): JsonResponse
    {
        $input = $request->validate([
            'finding_key' => ['required', 'string', 'min:16', 'max:180'],
            'control_key' => ['required', 'string', 'max:100'],
            'severity' => ['required', Rule::in(['critical', 'high', 'medium', 'low'])],
            'asset_reference' => ['required', 'string', 'min:8', 'max:256'],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'owner_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'due_at' => ['required', 'date', 'after:now'],
            'opened_at' => ['required', 'date'],
        ]);
        $result = $action->handle($request->user(), $input);

        return response()->json(
            ['data' => $result['finding'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function transitionFinding(
        Request $request,
        string $finding,
        TransitionSecurityFinding $action,
    ): JsonResponse {
        $input = $request->validate([
            'event_key' => ['required', 'string', 'min:16', 'max:180'],
            'transition' => ['required', Rule::in(['triaged', 'mitigated', 'risk_accepted', 'resolved'])],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'resolution_checksum' => ['nullable', 'regex:/^[a-f0-9]{64}$/'],
            'occurred_at' => ['required', 'date'],
        ]);
        $result = $action->handle($request->user(), $finding, $input);

        return response()->json([
            'data' => $result['finding'],
            'meta' => ['replayed' => $result['replayed']],
        ]);
    }

    public function recordAttestation(
        Request $request,
        RecordComplianceAttestation $action,
    ): JsonResponse {
        $input = $request->validate([
            'attestation_key' => ['required', 'string', 'min:16', 'max:180'],
            'framework_key' => ['required', Rule::in(['ISO27001', 'SOC2', 'GDPR', 'PDPL_SA', 'PDPA_PK', 'FERPA', 'COPPA'])],
            'scope_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'evidence_bundle_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'control_count' => ['required', 'integer', 'min:1'],
            'passed_control_count' => ['required', 'integer', 'min:0'],
            'exception_count' => ['required', 'integer', 'min:0'],
            'attested_at' => ['required', 'date'],
            'expires_at' => ['required', 'date', 'after:attested_at'],
        ]);
        $result = $action->handle($request->user(), $input);

        return response()->json(
            ['data' => $result['attestation'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function reconcile(
        Request $request,
        RecordPlatformSecurityReconciliation $action,
    ): JsonResponse {
        $input = $request->validate([
            'run_key' => ['required', 'string', 'min:16', 'max:180'],
            'source_system' => ['required', 'string', 'max:80'],
            'source_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'source_row_count' => ['required', 'integer', 'min:1'],
            'target_row_count' => ['required', 'integer', 'min:0'],
            'policy_count' => ['required', 'integer', 'min:0'],
            'rights_request_count' => ['required', 'integer', 'min:0'],
            'key_rotation_count' => ['required', 'integer', 'min:0'],
            'vendor_assessment_count' => ['required', 'integer', 'min:0'],
            'finding_count' => ['required', 'integer', 'min:0'],
            'attestation_count' => ['required', 'integer', 'min:0'],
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
