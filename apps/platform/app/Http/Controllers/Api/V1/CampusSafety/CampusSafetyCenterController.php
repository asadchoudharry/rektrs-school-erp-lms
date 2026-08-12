<?php

namespace App\Http\Controllers\Api\V1\CampusSafety;

use App\Domain\CampusSafety\GovernedCampusSafetyOperations;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class CampusSafetyCenterController extends Controller
{
    public function catalog(Request $request, GovernedCampusSafetyOperations $operations): JsonResponse
    {
        return response()->json(['data' => $operations->catalog($request->user(), $request->validate([
            'campus_id' => ['nullable', 'uuid'],
            'severity' => ['nullable', Rule::in(['advisory', 'minor', 'major', 'critical'])],
            'command_state' => ['nullable', Rule::in(['opened', 'command_active', 'accountability_active', 'reunification_active', 'stabilized', 'resolved'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]))]);
    }

    public function stagePolicy(Request $request, GovernedCampusSafetyOperations $operations): JsonResponse
    {
        return $this->created($operations->stagePolicy($request->user(), $request->validate([
            'policy_key' => ['required', 'string', 'min:16', 'max:180'],
            'version' => ['required', 'integer', 'min:1'],
            'accountability_sla_minutes' => ['required', 'integer', 'min:1', 'max:120'],
            'missing_person_sla_minutes' => ['required', 'integer', 'min:1', 'max:60'],
            'incident_rules_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'reunification_rules_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'public_update_rules_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'effective_at' => ['nullable', 'date', 'after:now'],
        ])));
    }

    public function approvePolicy(Request $request, string $policy, GovernedCampusSafetyOperations $operations): JsonResponse
    {
        return response()->json(['data' => $operations->approvePolicy($request->user(), $policy, $request->validate([
            'incident_rules_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'reunification_rules_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'public_update_rules_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]))]);
    }

    public function riskPlan(Request $request, GovernedCampusSafetyOperations $operations): JsonResponse
    {
        return $this->created($operations->registerRiskPlan($request->user(), $request->validate([
            'plan_key' => ['required', 'string', 'min:16', 'max:180'], 'campus_id' => ['required', 'uuid'],
            'hazard_code' => ['required', Rule::in(['fire', 'earthquake', 'severe_weather', 'security', 'medical', 'utility', 'transport'])],
            'zone_roster_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'route_map_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'contact_tree_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'review_due_on' => ['required', 'date', 'after:today'],
        ])));
    }

    public function drill(Request $request, GovernedCampusSafetyOperations $operations): JsonResponse
    {
        return $this->created($operations->scheduleDrill($request->user(), $request->validate([
            'drill_key' => ['required', 'string', 'min:16', 'max:180'], 'campus_id' => ['required', 'uuid'],
            'risk_plan_id' => ['required', 'uuid'],
            'drill_type' => ['required', Rule::in(['evacuation', 'lockdown', 'shelter', 'medical', 'reunification'])],
            'scheduled_at' => ['required', 'date', 'after:now'],
            'schedule_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ])));
    }

    public function completeDrill(Request $request, string $drill, GovernedCampusSafetyOperations $operations): JsonResponse
    {
        return response()->json(['data' => $operations->completeDrill($request->user(), $drill, $request->validate([
            'started_at' => ['required', 'date'], 'completed_at' => ['required', 'date', 'after:started_at'],
            'completion_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'observations' => ['required', 'array', 'min:1', 'max:100'],
            'observations.*.zone_code' => ['required', 'regex:/^[A-Z0-9_-]{2,48}$/', 'distinct'],
            'observations.*.expected_count' => ['required', 'integer', 'min:0'],
            'observations.*.accounted_count' => ['required', 'integer', 'min:0'],
            'observations.*.exception_count' => ['required', 'integer', 'min:0'],
            'observations.*.evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]))]);
    }

    public function incident(Request $request, GovernedCampusSafetyOperations $operations): JsonResponse
    {
        return $this->created($operations->openIncident($request->user(), $request->validate([
            'incident_key' => ['required', 'string', 'min:16', 'max:180'], 'campus_id' => ['required', 'uuid'],
            'risk_plan_id' => ['required', 'uuid'],
            'incident_type' => ['required', Rule::in(['fire', 'earthquake', 'severe_weather', 'security', 'medical', 'utility', 'transport'])],
            'severity' => ['required', Rule::in(['advisory', 'minor', 'major', 'critical'])],
            'summary_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'], 'opened_at' => ['required', 'date'],
        ])));
    }

    public function transitionIncident(Request $request, string $incident, GovernedCampusSafetyOperations $operations): JsonResponse
    {
        return response()->json(['data' => $operations->transitionIncident($request->user(), $incident, $request->validate([
            'sequence' => ['required', 'integer', 'min:2'],
            'transition_code' => ['required', Rule::in(['command_active', 'accountability_active', 'reunification_active', 'stabilized', 'resolved'])],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'], 'occurred_at' => ['required', 'date'],
        ]))]);
    }

    public function accountability(Request $request, string $incident, GovernedCampusSafetyOperations $operations): JsonResponse
    {
        return $this->created($operations->captureAccountability($request->user(), $incident, $request->validate([
            'snapshot_key' => ['required', 'string', 'min:16', 'max:180'],
            'expected_count' => ['required', 'integer', 'min:0'], 'safe_count' => ['required', 'integer', 'min:0'],
            'assisted_count' => ['required', 'integer', 'min:0'], 'missing_count' => ['required', 'integer', 'min:0'],
            'unknown_count' => ['required', 'integer', 'min:0'],
            'roster_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'], 'captured_at' => ['required', 'date'],
        ])));
    }

    public function missingPerson(Request $request, string $incident, GovernedCampusSafetyOperations $operations): JsonResponse
    {
        return $this->created($operations->recordMissingPerson($request->user(), $incident, $request->validate([
            'source_snapshot_id' => ['required', 'uuid'], 'person_reference' => ['required', 'string', 'min:8', 'max:256'],
            'assigned_to_reference' => ['required', 'string', 'min:8', 'max:256'],
            'status' => ['required', Rule::in(['open', 'located', 'resolved'])],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'resolution_checksum' => ['nullable', 'regex:/^[a-f0-9]{64}$/'],
            'opened_at' => ['required', 'date'], 'resolved_at' => ['nullable', 'date', 'after_or_equal:opened_at'],
        ])));
    }

    public function reunification(Request $request, string $incident, GovernedCampusSafetyOperations $operations): JsonResponse
    {
        return $this->created($operations->openReunification($request->user(), $incident, $request->validate([
            'session_key' => ['required', 'string', 'min:16', 'max:180'],
            'site_code' => ['required', 'regex:/^[A-Z0-9_-]{2,48}$/'],
            'guardian_rules_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'], 'opened_at' => ['required', 'date'],
        ])));
    }

    public function release(Request $request, string $session, GovernedCampusSafetyOperations $operations): JsonResponse
    {
        return $this->created($operations->recordRelease($request->user(), $session, $request->validate([
            'student_reference' => ['required', 'string', 'min:8', 'max:256'],
            'authority_reference' => ['required', 'string', 'min:8', 'max:256'],
            'authority_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'release_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'], 'released_at' => ['required', 'date'],
        ])));
    }

    public function publicUpdate(Request $request, string $incident, GovernedCampusSafetyOperations $operations): JsonResponse
    {
        return $this->created($operations->issuePublicUpdate($request->user(), $incident, $request->validate([
            'update_key' => ['required', 'string', 'min:16', 'max:180'],
            'audience_code' => ['required', Rule::in(['staff', 'families', 'campus', 'authorities', 'public'])],
            'channel_set_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'message_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'prepared_by_reference' => ['required', 'string', 'min:8', 'max:256'], 'issued_at' => ['required', 'date'],
        ])));
    }

    public function afterAction(Request $request, string $incident, GovernedCampusSafetyOperations $operations): JsonResponse
    {
        return $this->created($operations->closeAfterAction($request->user(), $incident, $request->validate([
            'findings_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'actions_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'owner_reference' => ['required', 'string', 'min:8', 'max:256'],
            'due_on' => ['required', 'date', 'after_or_equal:today'], 'closed_at' => ['required', 'date'],
        ])));
    }

    public function reconciliation(Request $request, GovernedCampusSafetyOperations $operations): JsonResponse
    {
        return $this->created($operations->reconcile($request->user(), $request->validate([
            'reconciliation_key' => ['required', 'string', 'min:16', 'max:180'],
            'snapshot_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'plan_count' => ['required', 'integer', 'min:0'], 'drill_count' => ['required', 'integer', 'min:0'],
            'incident_count' => ['required', 'integer', 'min:0'], 'accountability_snapshot_count' => ['required', 'integer', 'min:0'],
            'missing_person_count' => ['required', 'integer', 'min:0'], 'reunification_receipt_count' => ['required', 'integer', 'min:0'],
            'public_update_count' => ['required', 'integer', 'min:0'], 'after_action_count' => ['required', 'integer', 'min:0'],
            'control_count' => ['required', 'integer', 'min:21', 'max:21'],
            'passed_control_count' => ['required', 'integer', 'min:21', 'max:21'],
            'blocking_item_count' => ['required', 'integer', 'min:0', 'max:0'], 'verified_at' => ['required', 'date'],
        ])));
    }

    private function created(array $result): JsonResponse
    {
        return response()->json($result, $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }
}
