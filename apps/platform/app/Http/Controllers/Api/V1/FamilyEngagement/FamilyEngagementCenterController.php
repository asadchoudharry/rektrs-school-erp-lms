<?php

namespace App\Http\Controllers\Api\V1\FamilyEngagement;

use App\Domain\FamilyEngagement\GovernedFamilyEngagementOperations;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class FamilyEngagementCenterController extends Controller
{
    public function catalog(Request $request, GovernedFamilyEngagementOperations $operations): JsonResponse
    {
        return response()->json(['data' => $operations->catalog($request->user(), $request->validate([
            'status' => ['nullable', Rule::in(['submitted', 'triaged', 'in_progress', 'waiting_family', 'resolved', 'rejected'])],
            'request_type' => ['nullable', Rule::in(['document', 'meeting', 'absence', 'transport', 'fee', 'profile', 'leave', 'pickup'])],
            'priority' => ['nullable', Rule::in(['normal', 'high', 'urgent'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]))]);
    }

    public function stagePolicy(Request $request, GovernedFamilyEngagementOperations $operations): JsonResponse
    {
        $result = $operations->stagePolicy($request->user(), $request->validate([
            'policy_key' => ['required', 'string', 'min:16', 'max:180'],
            'version' => ['required', 'integer', 'min:1'],
            'request_sla_hours' => ['required', 'integer', 'min:1', 'max:720'],
            'complaint_sla_hours' => ['required', 'integer', 'min:1', 'max:2160'],
            'appeal_window_days' => ['required', 'integer', 'min:1', 'max:90'],
            'authority_rules_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'consent_rules_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'resolution_rules_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'effective_at' => ['nullable', 'date', 'after:now'],
        ]));

        return response()->json($result, $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function approvePolicy(
        Request $request,
        string $policy,
        GovernedFamilyEngagementOperations $operations,
    ): JsonResponse {
        return response()->json(['data' => $operations->approvePolicy($request->user(), $policy, $request->validate([
            'authority_rules_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'consent_rules_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'resolution_rules_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]))]);
    }

    public function guardianAuthority(Request $request, GovernedFamilyEngagementOperations $operations): JsonResponse
    {
        $result = $operations->recordGuardianAuthority($request->user(), $request->validate([
            'authority_key' => ['required', 'string', 'min:16', 'max:180'],
            'campus_id' => ['nullable', 'uuid'],
            'guardian_reference' => ['required', 'string', 'min:8', 'max:256'],
            'student_reference' => ['required', 'string', 'min:8', 'max:256'],
            'allowed_purposes' => ['required', 'array', 'min:1', 'max:12'],
            'allowed_purposes.*' => ['required', Rule::in(['submit_request', 'book_appointment', 'decide_consent', 'submit_complaint']), 'distinct'],
            'relationship_code' => ['required', Rule::in(['mother', 'father', 'guardian', 'authorized_carer', 'sponsor'])],
            'identity_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'authority_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'verified_at' => ['required', 'date'],
            'expires_at' => ['required', 'date', 'after:verified_at'],
        ]));

        return response()->json($result, $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function submitRequest(Request $request, GovernedFamilyEngagementOperations $operations): JsonResponse
    {
        $result = $operations->submitRequest($request->user(), $request->validate([
            'request_key' => ['required', 'string', 'min:16', 'max:180'],
            'authority_id' => ['required', 'uuid'],
            'campus_id' => ['nullable', 'uuid'],
            'student_reference' => ['required', 'string', 'min:8', 'max:256'],
            'request_type' => ['required', Rule::in(['document', 'meeting', 'absence', 'transport', 'fee', 'profile', 'leave', 'pickup'])],
            'summary_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'routing_code' => ['required', 'regex:/^[a-z][a-z0-9_.-]{2,63}$/'],
            'priority' => ['required', Rule::in(['normal', 'high', 'urgent'])],
            'submitted_at' => ['required', 'date'],
        ]));

        return response()->json($result, $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function transitionRequest(
        Request $request,
        string $familyRequest,
        GovernedFamilyEngagementOperations $operations,
    ): JsonResponse {
        return response()->json(['data' => $operations->transitionRequest($request->user(), $familyRequest, $request->validate([
            'sequence' => ['required', 'integer', 'min:2'],
            'transition_code' => ['required', Rule::in(['triaged', 'in_progress', 'waiting_family', 'resolved', 'rejected'])],
            'owner_reference' => ['nullable', 'string', 'min:8', 'max:256'],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'occurred_at' => ['required', 'date'],
        ]))]);
    }

    public function appointment(Request $request, GovernedFamilyEngagementOperations $operations): JsonResponse
    {
        $result = $operations->scheduleAppointment($request->user(), $request->validate([
            'appointment_key' => ['required', 'string', 'min:16', 'max:180'],
            'authority_id' => ['required', 'uuid'],
            'campus_id' => ['nullable', 'uuid'],
            'student_reference' => ['required', 'string', 'min:8', 'max:256'],
            'staff_reference' => ['required', 'string', 'min:8', 'max:256'],
            'purpose_code' => ['required', Rule::in(['parent_teacher', 'academic_review', 'finance_support', 'wellbeing_follow_up', 'admission_guidance'])],
            'channel' => ['required', Rule::in(['in_person', 'video', 'phone'])],
            'timezone' => ['required', 'timezone'],
            'starts_at' => ['required', 'date', 'after:now'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'slot_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]));

        return response()->json($result, $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function confirmAppointment(
        Request $request,
        string $appointment,
        GovernedFamilyEngagementOperations $operations,
    ): JsonResponse {
        return response()->json(['data' => $operations->confirmAppointment($request->user(), $appointment, $request->validate([
            'decision' => ['required', Rule::in(['confirmed', 'declined'])],
            'confirmation_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'confirmed_at' => ['required', 'date'],
        ]))]);
    }

    public function consentCampaign(Request $request, GovernedFamilyEngagementOperations $operations): JsonResponse
    {
        $result = $operations->createConsentCampaign($request->user(), $request->validate([
            'campaign_key' => ['required', 'string', 'min:16', 'max:180'],
            'purpose_code' => ['required', Rule::in(['trip', 'media', 'health_program', 'activity', 'data_sharing', 'ai_assistant'])],
            'version' => ['required', 'integer', 'min:1'],
            'audience_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'notice_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'approved_by_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'opens_at' => ['required', 'date'],
            'closes_at' => ['required', 'date', 'after:opens_at'],
        ]));

        return response()->json($result, $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function consentDecision(
        Request $request,
        string $campaign,
        GovernedFamilyEngagementOperations $operations,
    ): JsonResponse {
        $result = $operations->recordConsentDecision($request->user(), $campaign, $request->validate([
            'authority_id' => ['required', 'uuid'],
            'student_reference' => ['required', 'string', 'min:8', 'max:256'],
            'decision' => ['required', Rule::in(['granted', 'declined', 'withdrawn'])],
            'notice_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'decision_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'decided_at' => ['required', 'date'],
            'withdrawn_at' => ['nullable', 'date'],
        ]));

        return response()->json($result, $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function complaint(Request $request, GovernedFamilyEngagementOperations $operations): JsonResponse
    {
        $result = $operations->submitComplaint($request->user(), $request->validate([
            'complaint_key' => ['required', 'string', 'min:16', 'max:180'],
            'authority_id' => ['required', 'uuid'],
            'campus_id' => ['nullable', 'uuid'],
            'student_reference' => ['required', 'string', 'min:8', 'max:256'],
            'category_code' => ['required', Rule::in(['academic', 'finance', 'transport', 'staff_conduct', 'safety', 'privacy', 'service'])],
            'severity' => ['required', Rule::in(['low', 'medium', 'high', 'critical'])],
            'summary_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'investigator_reference' => ['required', 'string', 'min:8', 'max:256'],
            'submitted_at' => ['required', 'date'],
        ]));

        return response()->json($result, $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function appeal(
        Request $request,
        string $complaint,
        GovernedFamilyEngagementOperations $operations,
    ): JsonResponse {
        $result = $operations->decideAppeal($request->user(), $complaint, $request->validate([
            'appeal_key' => ['required', 'string', 'min:16', 'max:180'],
            'grounds_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'requested_by_reference' => ['required', 'string', 'min:8', 'max:256'],
            'decision' => ['required', Rule::in(['upheld', 'varied', 'overturned'])],
            'decision_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'requested_at' => ['required', 'date'],
            'decided_at' => ['required', 'date', 'after_or_equal:requested_at'],
        ]));

        return response()->json($result, $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function resolution(Request $request, GovernedFamilyEngagementOperations $operations): JsonResponse
    {
        $result = $operations->recordResolution($request->user(), $request->validate([
            'source_type' => ['required', Rule::in(['request', 'complaint'])],
            'source_id' => ['required', 'uuid'],
            'resolution_code' => ['required', 'regex:/^[a-z][a-z0-9_.-]{2,63}$/'],
            'resolution_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'family_ack_status' => ['required', Rule::in(['acknowledged', 'declined', 'not_required', 'expired'])],
            'ack_checksum' => ['nullable', 'regex:/^[a-f0-9]{64}$/'],
            'resolved_at' => ['required', 'date'],
            'acknowledged_at' => ['nullable', 'date', 'after_or_equal:resolved_at'],
        ]));

        return response()->json($result, $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function reconciliation(Request $request, GovernedFamilyEngagementOperations $operations): JsonResponse
    {
        $result = $operations->reconcile($request->user(), $request->validate([
            'reconciliation_key' => ['required', 'string', 'min:16', 'max:180'],
            'snapshot_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'authority_count' => ['required', 'integer', 'min:0'],
            'request_count' => ['required', 'integer', 'min:0'],
            'appointment_count' => ['required', 'integer', 'min:0'],
            'campaign_count' => ['required', 'integer', 'min:0'],
            'consent_receipt_count' => ['required', 'integer', 'min:0'],
            'complaint_count' => ['required', 'integer', 'min:0'],
            'appeal_count' => ['required', 'integer', 'min:0'],
            'resolution_count' => ['required', 'integer', 'min:0'],
            'control_count' => ['required', 'integer', 'size:20'],
            'passed_control_count' => ['required', 'integer', 'size:20'],
            'blocking_item_count' => ['required', 'integer', 'size:0'],
            'verified_at' => ['required', 'date'],
        ]));

        return response()->json($result, $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }
}
