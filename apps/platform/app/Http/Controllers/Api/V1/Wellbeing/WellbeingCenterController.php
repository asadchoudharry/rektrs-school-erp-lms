<?php

namespace App\Http\Controllers\Api\V1\Wellbeing;

use App\Domain\Wellbeing\GovernedWellbeingOperations;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class WellbeingCenterController extends Controller
{
    public function catalog(Request $request, GovernedWellbeingOperations $operations): JsonResponse
    {
        return response()->json(['data' => $operations->catalog($request->user(), $request->validate([
            'status' => ['nullable', Rule::in(['pending_approval', 'active', 'completed', 'cancelled'])],
            'source_type' => ['nullable', Rule::in(['clinic', 'safeguarding', 'behaviour'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]))]);
    }

    public function stagePolicy(Request $request, GovernedWellbeingOperations $operations): JsonResponse
    {
        $result = $operations->stagePolicy($request->user(), $request->validate([
            'policy_key' => ['required', 'string', 'min:16', 'max:180'],
            'version' => ['required', 'integer', 'min:1'],
            'clinical_retention_days' => ['required', 'integer', 'min:30', 'max:3650'],
            'safeguarding_retention_days' => ['required', 'integer', 'min:365', 'max:10950'],
            'safeguarding_thresholds_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'consent_rules_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'disclosure_rules_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'effective_at' => ['nullable', 'date', 'after:now'],
        ]));

        return response()->json($result, $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function approvePolicy(Request $request, string $policy, GovernedWellbeingOperations $operations): JsonResponse
    {
        return response()->json(['data' => $operations->approvePolicy($request->user(), $policy, $request->validate([
            'consent_rules_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'disclosure_rules_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]))]);
    }

    public function medicalProfile(Request $request, GovernedWellbeingOperations $operations): JsonResponse
    {
        $result = $operations->upsertMedicalProfile($request->user(), $request->validate([
            'campus_id' => ['nullable', 'uuid'],
            'student_reference' => ['required', 'string', 'min:8', 'max:256'],
            'profile_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'emergency_protocol_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'access_tier' => ['required', Rule::in(['clinical_only', 'emergency_minimum', 'authorized_care_team'])],
            'reviewed_at' => ['required', 'date'],
            'expires_at' => ['required', 'date', 'after:reviewed_at'],
        ]));

        return response()->json($result, $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function consent(Request $request, GovernedWellbeingOperations $operations): JsonResponse
    {
        $result = $operations->recordConsent($request->user(), $request->validate([
            'student_reference' => ['required', 'string', 'min:8', 'max:256'],
            'guardian_reference' => ['required', 'string', 'min:8', 'max:256'],
            'purpose_code' => ['required', Rule::in(['school_clinic_care', 'wellbeing_support', 'guardian_notification', 'external_referral'])],
            'consent_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'status' => ['required', Rule::in(['active', 'declined', 'revoked'])],
            'effective_at' => ['required', 'date'],
            'expires_at' => ['nullable', 'date'],
            'revoked_at' => ['nullable', 'date'],
        ]));

        return response()->json($result, $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function clinicEncounter(Request $request, GovernedWellbeingOperations $operations): JsonResponse
    {
        $result = $operations->recordClinicEncounter($request->user(), $request->validate([
            'encounter_key' => ['required', 'string', 'min:16', 'max:180'],
            'campus_id' => ['nullable', 'uuid'],
            'student_reference' => ['required', 'string', 'min:8', 'max:256'],
            'symptom_codes' => ['required', 'array', 'min:1', 'max:12'],
            'symptom_codes.*' => ['required', 'regex:/^[A-Z][A-Z0-9_-]{1,31}$/', 'distinct'],
            'action_code' => ['required', 'regex:/^[a-z][a-z0-9_-]{2,63}$/'],
            'disposition_code' => ['required', Rule::in(['returned_to_class', 'guardian_pickup', 'emergency_referral', 'scheduled_follow_up'])],
            'note_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'guardian_notification_status' => ['required', Rule::in(['not_required', 'queued', 'acknowledged', 'emergency_contacted'])],
            'emergency_override' => ['nullable', 'boolean'],
            'emergency_protocol_checksum' => ['nullable', 'regex:/^[a-f0-9]{64}$/'],
            'occurred_at' => ['required', 'date'],
            'follow_up_due_at' => ['nullable', 'date', 'after:occurred_at'],
        ]));

        return response()->json($result, $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function openSafeguardingCase(Request $request, GovernedWellbeingOperations $operations): JsonResponse
    {
        $result = $operations->openSafeguardingCase($request->user(), $request->validate([
            'case_key' => ['required', 'string', 'min:16', 'max:180'],
            'campus_id' => ['nullable', 'uuid'],
            'subject_reference' => ['required', 'string', 'min:8', 'max:256'],
            'owner_reference' => ['required', 'string', 'min:8', 'max:256'],
            'category_code' => ['required', Rule::in(['physical_safety', 'emotional_wellbeing', 'neglect', 'online_safety', 'peer_harm', 'other'])],
            'risk_level' => ['required', Rule::in(['low', 'medium', 'high', 'critical'])],
            'summary_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'occurred_at' => ['required', 'date'],
        ]));

        return response()->json($result, $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function transitionSafeguardingCase(
        Request $request,
        string $case,
        GovernedWellbeingOperations $operations,
    ): JsonResponse {
        return response()->json(['data' => $operations->transitionSafeguardingCase($request->user(), $case, $request->validate([
            'sequence' => ['required', 'integer', 'min:2'],
            'transition_code' => ['required', Rule::in(['triaged', 'referred', 'monitoring', 'closed'])],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'occurred_at' => ['required', 'date'],
        ]))]);
    }

    public function behaviourIncident(Request $request, GovernedWellbeingOperations $operations): JsonResponse
    {
        $result = $operations->recordBehaviourIncident($request->user(), $request->validate([
            'incident_key' => ['required', 'string', 'min:16', 'max:180'],
            'campus_id' => ['nullable', 'uuid'],
            'student_reference' => ['required', 'string', 'min:8', 'max:256'],
            'category_code' => ['required', 'regex:/^[a-z][a-z0-9_-]{2,63}$/'],
            'severity' => ['required', Rule::in(['positive', 'low', 'medium', 'high', 'critical'])],
            'points_delta' => ['required', 'integer', 'min:-100', 'max:100'],
            'description_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'reviewer_reference' => ['nullable', 'string', 'min:8', 'max:256'],
            'guardian_ack_status' => ['required', Rule::in(['not_required', 'queued', 'acknowledged', 'declined'])],
            'occurred_at' => ['required', 'date'],
        ]));

        return response()->json($result, $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function interventionPlan(Request $request, GovernedWellbeingOperations $operations): JsonResponse
    {
        $result = $operations->createInterventionPlan($request->user(), $request->validate([
            'plan_key' => ['required', 'string', 'min:16', 'max:180'],
            'student_reference' => ['required', 'string', 'min:8', 'max:256'],
            'source_type' => ['required', Rule::in(['clinic', 'safeguarding', 'behaviour'])],
            'source_id' => ['required', 'uuid'],
            'objective_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'owner_reference' => ['required', 'string', 'min:8', 'max:256'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'expires_at' => ['required', 'date', 'after:now'],
        ]));

        return response()->json($result, $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function approveInterventionPlan(
        Request $request,
        string $plan,
        GovernedWellbeingOperations $operations,
    ): JsonResponse {
        return response()->json(['data' => $operations->approveInterventionPlan($request->user(), $plan, $request->validate([
            'objective_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]))]);
    }

    public function reviewInterventionPlan(
        Request $request,
        string $plan,
        GovernedWellbeingOperations $operations,
    ): JsonResponse {
        $result = $operations->reviewInterventionPlan($request->user(), $plan, $request->validate([
            'sequence' => ['required', 'integer', 'min:1'],
            'outcome_code' => ['required', Rule::in(['on_track', 'adjusted', 'escalated', 'completed'])],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'occurred_at' => ['required', 'date'],
            'next_review_at' => ['nullable', 'date', 'after:occurred_at'],
        ]));

        return response()->json($result, Response::HTTP_CREATED);
    }

    public function disclosure(Request $request, GovernedWellbeingOperations $operations): JsonResponse
    {
        return response()->json(['data' => $operations->recordDisclosure($request->user(), $request->validate([
            'aggregate_type' => ['required', Rule::in(['medical_profile', 'clinic_encounter', 'safeguarding_case', 'behaviour_incident', 'intervention_plan'])],
            'aggregate_id' => ['required', 'uuid'],
            'purpose_code' => ['required', Rule::in(['emergency_care', 'authorized_case_review', 'guardian_update', 'statutory_referral'])],
            'recipient_role_code' => ['required', 'regex:/^[a-z][a-z0-9_.-]{2,63}$/'],
            'fields_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'policy_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'expires_at' => ['required', 'date', 'after:now'],
        ]))], Response::HTTP_CREATED);
    }

    public function reconciliation(Request $request, GovernedWellbeingOperations $operations): JsonResponse
    {
        $result = $operations->reconcile($request->user(), $request->validate([
            'reconciliation_key' => ['required', 'string', 'min:16', 'max:180'],
            'snapshot_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'medical_profile_count' => ['required', 'integer', 'min:0'],
            'consent_count' => ['required', 'integer', 'min:0'],
            'clinic_encounter_count' => ['required', 'integer', 'min:0'],
            'safeguarding_case_count' => ['required', 'integer', 'min:0'],
            'behaviour_incident_count' => ['required', 'integer', 'min:0'],
            'intervention_plan_count' => ['required', 'integer', 'min:0'],
            'control_count' => ['required', 'integer', 'size:19'],
            'passed_control_count' => ['required', 'integer', 'size:19'],
            'blocking_item_count' => ['required', 'integer', 'size:0'],
            'verified_at' => ['required', 'date'],
        ]));

        return response()->json($result, $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }
}
