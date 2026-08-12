<?php

namespace App\Http\Controllers\Api\V1\Academics;

use App\Domain\Academics\GovernedCurriculumQualityOperations;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class CurriculumQualityCenterController extends Controller
{
    public function catalog(Request $request, GovernedCurriculumQualityOperations $operations): JsonResponse
    {
        return response()->json(['data' => $operations->catalog($request->user(), $request->validate([
            'subject_code' => ['nullable', 'string', 'max:64'],
            'status' => ['nullable', Rule::in(['pending_approval', 'published', 'superseded'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]))]);
    }

    public function stagePolicy(Request $request, GovernedCurriculumQualityOperations $operations): JsonResponse
    {
        return $this->created($operations->stagePolicy($request->user(), $request->validate([
            'policy_key' => ['required', 'string', 'min:16', 'max:180'], 'version' => ['required', 'integer', 'min:1'],
            'framework_rules_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'lesson_rules_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'observation_rules_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'effective_at' => ['nullable', 'date', 'after:now'],
        ])));
    }

    public function approvePolicy(Request $request, string $policy, GovernedCurriculumQualityOperations $operations): JsonResponse
    {
        return response()->json(['data' => $operations->approvePolicy($request->user(), $policy, $request->validate([
            'framework_rules_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'lesson_rules_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'observation_rules_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]))]);
    }

    public function framework(Request $request, GovernedCurriculumQualityOperations $operations): JsonResponse
    {
        return $this->created($operations->createFramework($request->user(), $request->validate([
            'framework_key' => ['required', 'string', 'min:16', 'max:180'],
            'authority_code' => ['required', 'string', 'max:64'], 'program_code' => ['required', 'string', 'max:64'],
            'version' => ['required', 'integer', 'min:1'], 'content_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ])));
    }

    public function outcome(Request $request, string $framework, GovernedCurriculumQualityOperations $operations): JsonResponse
    {
        return $this->created($operations->createOutcome($request->user(), $framework, $request->validate([
            'outcome_key' => ['required', 'string', 'min:16', 'max:180'], 'outcome_code' => ['required', 'string', 'max:64'],
            'subject_code' => ['required', 'string', 'max:64'], 'stage_code' => ['required', 'string', 'max:64'],
            'descriptor_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'assessment_rule_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ])));
    }

    public function map(Request $request, GovernedCurriculumQualityOperations $operations): JsonResponse
    {
        return $this->created($operations->createMap($request->user(), $request->validate([
            'map_key' => ['required', 'string', 'min:16', 'max:180'], 'framework_id' => ['required', 'uuid'],
            'academic_session_id' => ['required', 'uuid'], 'class_reference' => ['required', 'string', 'min:8', 'max:256'],
            'subject_code' => ['required', 'string', 'max:64'], 'version' => ['required', 'integer', 'min:1'],
            'map_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ])));
    }

    public function approveMap(Request $request, string $map, GovernedCurriculumQualityOperations $operations): JsonResponse
    {
        return response()->json(['data' => $operations->approveMap($request->user(), $map, $request->validate([
            'map_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]))]);
    }

    public function unit(Request $request, string $map, GovernedCurriculumQualityOperations $operations): JsonResponse
    {
        return $this->created($operations->createUnit($request->user(), $map, $request->validate([
            'unit_key' => ['required', 'string', 'min:16', 'max:180'], 'sequence' => ['required', 'integer', 'min:1'],
            'title_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'outcome_set_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'planned_minutes' => ['required', 'integer', 'min:1', 'max:100000'],
            'starts_on' => ['required', 'date'], 'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
        ])));
    }

    public function lesson(Request $request, string $unit, GovernedCurriculumQualityOperations $operations): JsonResponse
    {
        return $this->created($operations->createLessonPlan($request->user(), $unit, $request->validate([
            'lesson_key' => ['required', 'string', 'min:16', 'max:180'], 'version' => ['required', 'integer', 'min:1'],
            'lesson_date' => ['required', 'date'], 'planned_minutes' => ['required', 'integer', 'min:1', 'max:600'],
            'objective_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'activity_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'assessment_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ])));
    }

    public function approveLesson(Request $request, string $lesson, GovernedCurriculumQualityOperations $operations): JsonResponse
    {
        return response()->json(['data' => $operations->approveLessonPlan($request->user(), $lesson, $request->validate([
            'objective_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'assessment_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]))]);
    }

    public function evidence(Request $request, string $lesson, GovernedCurriculumQualityOperations $operations): JsonResponse
    {
        return $this->created($operations->recordTeachingEvidence($request->user(), $lesson, $request->validate([
            'evidence_key' => ['required', 'string', 'min:16', 'max:180'],
            'delivery_status' => ['required', Rule::in(['delivered', 'partially_delivered', 'rescheduled', 'cancelled'])],
            'actual_minutes' => ['required', 'integer', 'min:0', 'max:600'],
            'attendance_snapshot_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'], 'occurred_at' => ['required', 'date'],
        ])));
    }

    public function homework(Request $request, string $lesson, GovernedCurriculumQualityOperations $operations): JsonResponse
    {
        return $this->created($operations->linkHomework($request->user(), $lesson, $request->validate([
            'homework_reference' => ['required', 'string', 'min:8', 'max:256'],
            'outcome_set_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'rubric_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'], 'due_at' => ['required', 'date', 'after:now'],
        ])));
    }

    public function observation(Request $request, string $lesson, GovernedCurriculumQualityOperations $operations): JsonResponse
    {
        return $this->created($operations->observeLesson($request->user(), $lesson, $request->validate([
            'observation_key' => ['required', 'string', 'min:16', 'max:180'],
            'teacher_reference' => ['required', 'string', 'min:8', 'max:256'],
            'rubric_version' => ['required', 'string', 'max:32'],
            'score_basis_points' => ['required', 'integer', 'min:0', 'max:10000'],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'], 'observed_at' => ['required', 'date'],
        ])));
    }

    public function recovery(Request $request, string $map, GovernedCurriculumQualityOperations $operations): JsonResponse
    {
        return $this->created($operations->createRecoveryPlan($request->user(), $map, $request->validate([
            'recovery_key' => ['required', 'string', 'min:16', 'max:180'],
            'gap_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'action_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'owner_reference' => ['required', 'string', 'min:8', 'max:256'],
            'target_basis_points' => ['required', 'integer', 'min:1', 'max:10000'], 'due_on' => ['required', 'date', 'after:today'],
        ])));
    }

    public function calendar(Request $request, GovernedCurriculumQualityOperations $operations): JsonResponse
    {
        return $this->created($operations->createCalendarEvent($request->user(), $request->validate([
            'event_key' => ['required', 'string', 'min:16', 'max:180'], 'academic_session_id' => ['required', 'uuid'],
            'event_type' => ['required', Rule::in(['term', 'assessment', 'holiday', 'activity', 'professional_development', 'parent_event'])],
            'audience_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'event_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'starts_at' => ['required', 'date'], 'ends_at' => ['required', 'date', 'after:starts_at'],
            'timezone' => ['required', 'timezone:all'],
        ])));
    }

    public function reconciliation(Request $request, GovernedCurriculumQualityOperations $operations): JsonResponse
    {
        return $this->created($operations->reconcile($request->user(), $request->validate([
            'reconciliation_key' => ['required', 'string', 'min:16', 'max:180'],
            'snapshot_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'framework_count' => ['required', 'integer', 'min:0'], 'outcome_count' => ['required', 'integer', 'min:0'],
            'map_count' => ['required', 'integer', 'min:0'], 'unit_count' => ['required', 'integer', 'min:0'],
            'lesson_count' => ['required', 'integer', 'min:0'], 'teaching_evidence_count' => ['required', 'integer', 'min:0'],
            'observation_count' => ['required', 'integer', 'min:0'], 'recovery_plan_count' => ['required', 'integer', 'min:0'],
            'calendar_event_count' => ['required', 'integer', 'min:0'],
            'control_count' => ['required', 'integer', 'min:22', 'max:22'],
            'passed_control_count' => ['required', 'integer', 'min:22', 'max:22'],
            'blocking_item_count' => ['required', 'integer', 'min:0', 'max:0'], 'verified_at' => ['required', 'date'],
        ])));
    }

    private function created(array $result): JsonResponse
    {
        return response()->json($result, $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }
}
