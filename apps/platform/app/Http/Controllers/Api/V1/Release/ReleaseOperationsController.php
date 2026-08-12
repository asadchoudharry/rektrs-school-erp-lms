<?php

namespace App\Http\Controllers\Api\V1\Release;

use App\Domain\Release\Actions\CreateReleaseCutoverPlan;
use App\Domain\Release\Actions\DecideProductionRelease;
use App\Domain\Release\Actions\PrepareReleaseCandidate;
use App\Domain\Release\Actions\RecordReleaseEvidenceRun;
use App\Domain\Release\Actions\RecordReleaseMigrationRehearsal;
use App\Domain\Release\Actions\RecordReleaseRestoreDrill;
use App\Domain\Release\Actions\SignOffReleaseUat;
use App\Domain\Release\Models\ReleaseCandidate;
use App\Domain\Release\Models\ReleaseCutoverPlan;
use App\Domain\Release\Models\ReleaseMigrationRehearsal;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ReleaseOperationsController extends Controller
{
    public function rehearsal(Request $request, RecordReleaseMigrationRehearsal $record): JsonResponse
    {
        $result = $record->handle($request->user(), $request->validate($this->rehearsalRules()));

        return response()->json(['data' => $result['rehearsal'], 'meta' => ['replayed' => $result['replayed']]], $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function evidence(Request $request, RecordReleaseEvidenceRun $record): JsonResponse
    {
        $result = $record->handle($request->user(), $request->validate($this->evidenceRules()));

        return response()->json(['data' => $result['run'], 'meta' => ['replayed' => $result['replayed']]], $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function restore(Request $request, RecordReleaseRestoreDrill $record): JsonResponse
    {
        $result = $record->handle($request->user(), $request->validate($this->restoreRules()));

        return response()->json(['data' => $result['drill'], 'meta' => ['replayed' => $result['replayed']]], $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function uat(Request $request, SignOffReleaseUat $sign): JsonResponse
    {
        $result = $sign->handle($request->user(), $request->validate($this->uatRules()));

        return response()->json(['data' => $result['signoff'], 'meta' => ['replayed' => $result['replayed']]], $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function candidate(Request $request, ReleaseMigrationRehearsal $rehearsal, PrepareReleaseCandidate $prepare): JsonResponse
    {
        $result = $prepare->handle($request->user(), $rehearsal, $request->validate($this->candidateRules()));

        return response()->json(['data' => $result['candidate'], 'meta' => ['replayed' => $result['replayed']]], $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function cutover(Request $request, ReleaseCandidate $candidate, CreateReleaseCutoverPlan $create): JsonResponse
    {
        $result = $create->handle($request->user(), $candidate, $request->validate($this->cutoverRules()));

        return response()->json(['data' => $result['plan'], 'meta' => ['replayed' => $result['replayed']]], $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function decision(Request $request, ReleaseCandidate $candidate, ReleaseCutoverPlan $plan, DecideProductionRelease $decide): JsonResponse
    {
        return response()->json(['data' => $decide->handle(
            $request->user(),
            $candidate,
            $plan,
            $request->validate([
                'decision_key' => ['required', 'string', 'min:16', 'max:180'],
                'decision' => ['required', 'in:go,no_go'],
                'reason_code' => ['required', 'string', 'max:64'],
                'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            ]),
        )], Response::HTTP_CREATED);
    }

    /** @return array<string, list<string>> */
    private function rehearsalRules(): array
    {
        return [
            'rehearsal_key' => ['required', 'string', 'min:16', 'max:180'],
            'source_system' => ['required', 'string', 'max:80'],
            'source_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'mapping_version' => ['required', 'string', 'max:48'],
            'source_row_count' => ['required', 'integer', 'min:1'],
            'target_row_count' => ['required', 'integer', 'min:0'],
            'control_count' => ['required', 'integer', 'min:1', 'max:200'],
            'passed_control_count' => ['required', 'integer', 'min:0', 'max:200'],
            'blocking_item_count' => ['required', 'integer', 'min:0'],
            'report_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'rollback_checkpoint_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'rehearsed_at' => ['required', 'date'],
        ];
    }

    /** @return array<string, list<string>> */
    private function evidenceRules(): array
    {
        return [
            'run_key' => ['required', 'string', 'min:16', 'max:180'],
            'evidence_type' => ['required', 'in:cross_tenant_security,runtime_acceptance,performance,accessibility,provider_resilience'],
            'environment' => ['required', 'in:rehearsal,staging,production_like'],
            'scenario_count' => ['required', 'integer', 'min:1'],
            'passed_scenario_count' => ['required', 'integer', 'min:0'],
            'critical_failure_count' => ['required', 'integer', 'min:0'],
            'foreign_tenant_access_count' => ['required', 'integer', 'min:0'],
            'p95_latency_ms' => ['nullable', 'integer', 'min:0'],
            'result_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'executed_at' => ['required', 'date'],
        ];
    }

    /** @return array<string, list<string>> */
    private function restoreRules(): array
    {
        return [
            'drill_key' => ['required', 'string', 'min:16', 'max:180'],
            'backup_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'restore_environment_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'measured_rpo_seconds' => ['required', 'integer', 'min:0'],
            'measured_rto_seconds' => ['required', 'integer', 'min:1'],
            'control_totals_match' => ['required', 'boolean'],
            'verification_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'executed_by' => ['required', 'uuid'],
            'restored_at' => ['required', 'date'],
        ];
    }

    /** @return array<string, list<string>> */
    private function uatRules(): array
    {
        return [
            'signoff_key' => ['required', 'string', 'min:16', 'max:180'],
            'cohort' => ['required', 'in:institution_administrator,teacher_examination,finance_admissions,student_guardian'],
            'journey_count' => ['required', 'integer', 'min:1'],
            'passed_journey_count' => ['required', 'integer', 'min:0'],
            'blocking_defect_count' => ['required', 'integer', 'min:0'],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'signed_at' => ['required', 'date'],
        ];
    }

    /** @return array<string, list<string>> */
    private function candidateRules(): array
    {
        return [
            'candidate_key' => ['required', 'string', 'min:16', 'max:180'],
            'version' => ['required', 'string', 'max:48'],
            'source_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'artifact_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'sbom_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'provenance_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'evidence_manifest_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'evidence_expires_at' => ['required', 'date', 'after:now'],
        ];
    }

    /** @return array<string, list<string>> */
    private function cutoverRules(): array
    {
        return [
            'plan_key' => ['required', 'string', 'min:16', 'max:180'],
            'timezone' => ['required', 'timezone:all'],
            'scheduled_at' => ['required', 'date', 'after:now'],
            'read_only_window_minutes' => ['required', 'integer', 'min:5', 'max:240'],
            'pre_cutover_checkpoint_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'rollback_plan_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ];
    }
}
