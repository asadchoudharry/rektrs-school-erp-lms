<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\AcademicYear\GovernedAcademicYearRollover;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class AcademicYearRolloverController extends Controller
{
    public function plan(Request $request, GovernedAcademicYearRollover $operations): JsonResponse
    {
        $result = $operations->createPlan($request->user(), $request->validate([
            'plan_key' => ['required', 'string', 'min:16', 'max:180'],
            'source_academic_session_id' => ['required', 'uuid'],
            'target_academic_session_id' => ['required', 'uuid', 'different:source_academic_session_id'],
            'academic_year_code' => ['required', 'string', 'min:4', 'max:32'],
            'timezone' => ['required', 'timezone'],
            'version' => ['required', 'integer', 'min:1'],
            'expected_student_count' => ['required', 'integer', 'min:1'],
            'expected_section_count' => ['required', 'integer', 'min:1'],
            'source_scope_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'target_structure_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'rollback_checkpoint_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]));

        return response()->json(['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function readiness(Request $request, string $plan, GovernedAcademicYearRollover $operations): JsonResponse
    {
        $result = $operations->recordReadiness($request->user(), $plan, $request->validate([
            'snapshot_key' => ['required', 'string', 'min:16', 'max:180'],
            'expected_result_lock_count' => ['required', 'integer', 'min:0'],
            'observed_result_lock_count' => ['required', 'integer', 'min:0'],
            'open_finance_item_count' => ['required', 'integer', 'min:0'],
            'unresolved_attendance_item_count' => ['required', 'integer', 'min:0'],
            'structure_mapping_blocker_count' => ['required', 'integer', 'min:0'],
            'control_count' => ['required', 'integer', 'min:1', 'max:100'],
            'passed_control_count' => ['required', 'integer', 'min:0', 'max:100'],
            'result_control_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'finance_control_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'operations_control_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'report_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'assessed_at' => ['required', 'date'],
        ]));

        return response()->json(['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function decision(Request $request, string $plan, GovernedAcademicYearRollover $operations): JsonResponse
    {
        $result = $operations->recordDecision($request->user(), $plan, $request->validate([
            'decision_key' => ['required', 'string', 'min:16', 'max:180'],
            'student_reference_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'source_section_reference_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'target_section_reference_hash' => ['nullable', 'regex:/^[a-f0-9]{64}$/'],
            'decision' => ['required', Rule::in(['promote', 'retain', 'graduate', 'transfer', 'withdraw'])],
            'fee_carry_forward_minor' => ['required', 'integer', 'min:0'],
            'sequence' => ['required', 'integer', 'min:1'],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'recorded_at' => ['required', 'date'],
        ]));

        return response()->json(['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function approve(Request $request, string $plan, GovernedAcademicYearRollover $operations): JsonResponse
    {
        return response()->json(['data' => $operations->approve($request->user(), $plan, $request->validate([
            'decision_set_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'approved_at' => ['required', 'date'],
        ]))]);
    }

    public function chunk(Request $request, string $plan, GovernedAcademicYearRollover $operations): JsonResponse
    {
        $result = $operations->recordChunk($request->user(), $plan, $request->validate([
            'chunk_key' => ['required', 'string', 'min:16', 'max:180'],
            'sequence' => ['required', 'integer', 'min:1'],
            'source_row_count' => ['required', 'integer', 'min:1'],
            'target_row_count' => ['required', 'integer', 'min:1'],
            'promoted_count' => ['required', 'integer', 'min:0'],
            'retained_count' => ['required', 'integer', 'min:0'],
            'graduated_count' => ['required', 'integer', 'min:0'],
            'closed_count' => ['required', 'integer', 'min:0'],
            'ledger_debit_minor' => ['required', 'integer', 'min:0'],
            'ledger_credit_minor' => ['required', 'integer', 'min:0'],
            'source_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'target_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'prior_checkpoint_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'chunk_receipt_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'executed_at' => ['required', 'date'],
        ]));

        return response()->json(['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function reconcile(Request $request, string $plan, GovernedAcademicYearRollover $operations): JsonResponse
    {
        $result = $operations->reconcile($request->user(), $plan, $request->validate([
            'run_key' => ['required', 'string', 'min:16', 'max:180'],
            'decision_count' => ['required', 'integer', 'min:1'],
            'source_row_count' => ['required', 'integer', 'min:1'],
            'target_row_count' => ['required', 'integer', 'min:1'],
            'ledger_debit_minor' => ['required', 'integer', 'min:0'],
            'ledger_credit_minor' => ['required', 'integer', 'min:0'],
            'control_count' => ['required', 'integer', 'min:1', 'max:100'],
            'passed_control_count' => ['required', 'integer', 'min:0', 'max:100'],
            'blocking_item_count' => ['required', 'integer', 'min:0'],
            'student_control_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'finance_control_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'operations_control_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'report_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'reconciled_at' => ['required', 'date'],
        ]));

        return response()->json(['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function complete(Request $request, string $plan, GovernedAcademicYearRollover $operations): JsonResponse
    {
        return response()->json(['data' => $operations->complete($request->user(), $plan, $request->validate([
            'reconciliation_report_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'completion_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'completed_at' => ['required', 'date'],
        ]))]);
    }

    public function rollback(Request $request, string $plan, GovernedAcademicYearRollover $operations): JsonResponse
    {
        return response()->json(['data' => $operations->rollback($request->user(), $plan, $request->validate([
            'rollback_key' => ['required', 'string', 'min:16', 'max:180'],
            'checkpoint_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'expected_restore_count' => ['required', 'integer', 'min:1'],
            'observed_restore_count' => ['required', 'integer', 'min:1'],
            'restore_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'requested_by_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'verified_by_hash' => ['required', 'different:requested_by_hash', 'regex:/^[a-f0-9]{64}$/'],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'rolled_back_at' => ['required', 'date'],
        ]))], Response::HTTP_CREATED);
    }
}
