<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\Workflow\GovernedWorkflowOperations;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class WorkflowCenterController extends Controller
{
    public function inbox(Request $request, GovernedWorkflowOperations $operations): JsonResponse
    {
        return response()->json($operations->inbox($request->user(), $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'delegated', 'returned', 'approved', 'escalated', 'completed', 'rejected'])],
            'source_domain' => ['nullable', Rule::in($this->domains())],
            'priority' => ['nullable', Rule::in(['low', 'normal', 'high', 'critical'])],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
        ])));
    }

    public function stageDefinition(Request $request, GovernedWorkflowOperations $operations): JsonResponse
    {
        $result = $operations->stageDefinition($request->user(), $request->validate([
            'definition_key' => ['required', 'string', 'min:16', 'max:180'],
            'workflow_code' => ['required', 'regex:/^[a-z][a-z0-9_.-]{2,79}$/'],
            'source_domain' => ['required', Rule::in($this->domains())],
            'version' => ['required', 'integer', 'min:1'],
            'step_count' => ['required', 'integer', 'min:1', 'max:20'],
            'approval_quorum' => ['required', 'integer', 'min:1', 'max:10'],
            'sla_minutes' => ['required', 'integer', 'min:5', 'max:43200'],
            'definition_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]));

        return response()->json(
            ['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function approveDefinition(
        Request $request,
        string $definition,
        GovernedWorkflowOperations $operations,
    ): JsonResponse {
        return response()->json(['data' => $operations->approveDefinition($request->user(), $definition, $request->validate([
            'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'active_from' => ['required', 'date'],
        ]))]);
    }

    public function openTask(Request $request, GovernedWorkflowOperations $operations): JsonResponse
    {
        $result = $operations->openTask($request->user(), $request->validate([
            'task_key' => ['required', 'string', 'min:16', 'max:180'],
            'definition_id' => ['required', 'uuid'],
            'source_domain' => ['required', Rule::in($this->domains())],
            'source_type' => ['required', 'regex:/^[a-z][a-z0-9_.-]{2,79}$/'],
            'source_reference_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'subject_reference_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'title_code' => ['required', 'regex:/^[a-z][a-z0-9_.-]{2,99}$/'],
            'priority' => ['required', Rule::in(['low', 'normal', 'high', 'critical'])],
            'payload_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'assignment_key' => ['required', 'string', 'min:16', 'max:180'],
            'role_key' => ['required', 'regex:/^[a-z][a-z0-9_]{2,79}$/'],
            'assignee_reference_hash' => ['nullable', 'regex:/^[a-f0-9]{64}$/'],
            'sla_due_at' => ['required', 'date', 'after:now'],
        ]));

        return response()->json(
            ['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function delegateTask(
        Request $request,
        string $task,
        GovernedWorkflowOperations $operations,
    ): JsonResponse {
        return response()->json(['data' => $operations->delegateTask($request->user(), $task, $request->validate([
            'delegation_key' => ['required', 'string', 'min:16', 'max:180'],
            'expected_version' => ['required', 'integer', 'min:1'],
            'requested_by_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'delegate_reference_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'scope_code' => ['required', 'regex:/^[a-z][a-z0-9_.-]{2,79}$/'],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'starts_at' => ['required', 'date'],
            'expires_at' => ['required', 'date', 'after:starts_at'],
        ]))], Response::HTTP_CREATED);
    }

    public function decideTask(
        Request $request,
        string $task,
        GovernedWorkflowOperations $operations,
    ): JsonResponse {
        $result = $operations->decideTask($request->user(), $task, $request->validate([
            'decision_key' => ['required', 'string', 'min:16', 'max:180'],
            'expected_version' => ['required', 'integer', 'min:1'],
            'outcome' => ['required', Rule::in(['approve', 'reject', 'return'])],
            'reason_code' => ['required', 'regex:/^[a-z][a-z0-9_.-]{2,63}$/'],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'decided_at' => ['required', 'date'],
        ]));

        return response()->json(
            ['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function escalateTask(
        Request $request,
        string $task,
        GovernedWorkflowOperations $operations,
    ): JsonResponse {
        return response()->json(['data' => $operations->escalateTask($request->user(), $task, $request->validate([
            'escalation_key' => ['required', 'string', 'min:16', 'max:180'],
            'level' => ['required', 'integer', 'min:1', 'max:5'],
            'from_role_key' => ['required', 'regex:/^[a-z][a-z0-9_]{2,79}$/'],
            'to_role_key' => ['required', 'regex:/^[a-z][a-z0-9_]{2,79}$/', 'different:from_role_key'],
            'reason_code' => ['required', 'regex:/^[a-z][a-z0-9_.-]{2,63}$/'],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]))], Response::HTTP_CREATED);
    }

    public function completeTask(
        Request $request,
        string $task,
        GovernedWorkflowOperations $operations,
    ): JsonResponse {
        return response()->json(['data' => $operations->completeTask($request->user(), $task, $request->validate([
            'decision_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'source_outcome_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'completed_at' => ['required', 'date'],
        ]))]);
    }

    public function reconcile(Request $request, GovernedWorkflowOperations $operations): JsonResponse
    {
        $result = $operations->reconcile($request->user(), $request->validate([
            'run_key' => ['required', 'string', 'min:16', 'max:180'],
            'source_task_count' => ['required', 'integer', 'min:0'],
            'inbox_task_count' => ['required', 'integer', 'min:0'],
            'assigned_task_count' => ['required', 'integer', 'min:0'],
            'decision_count' => ['required', 'integer', 'min:0'],
            'terminal_task_count' => ['required', 'integer', 'min:0'],
            'overdue_task_count' => ['required', 'integer', 'min:0'],
            'control_count' => ['required', 'integer', 'min:1', 'max:100'],
            'passed_control_count' => ['required', 'integer', 'min:0', 'max:100'],
            'blocking_item_count' => ['required', 'integer', 'min:0'],
            'task_control_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'decision_control_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'sla_control_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'report_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'reconciled_at' => ['required', 'date'],
        ]));

        return response()->json(
            ['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    private function domains(): array
    {
        return [
            'admissions',
            'academics',
            'attendance',
            'exams',
            'finance',
            'hr',
            'inventory',
            'transport',
            'hostel',
            'library',
            'lms',
            'communications',
            'documents',
            'platform',
        ];
    }
}
