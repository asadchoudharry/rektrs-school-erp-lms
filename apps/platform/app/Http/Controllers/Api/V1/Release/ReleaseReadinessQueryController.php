<?php

namespace App\Http\Controllers\Api\V1\Release;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Identity\Models\TenantMembership;
use App\Domain\Sis\Models\SisPortalIdentity;
use App\Http\Controllers\Controller;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final class ReleaseReadinessQueryController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        $scope = $this->scope($request, 'release.overview.read');
        $passedEvidence = fn (string $type): bool => $this->tenantRows('release_evidence_runs', $scope)
            ->where('evidence_type', $type)->where('status', 'passed')->exists();
        $signedCohorts = $this->tenantRows('release_uat_signoffs', $scope)->where('status', 'signed')
            ->distinct()->count('cohort');
        $reconciledMigration = $this->tenantRows('release_migration_rehearsals', $scope)
            ->where('status', 'reconciled')->where('blocking_item_count', 0)->exists();
        $passedRestore = $this->tenantRows('release_restore_drills', $scope)->where('status', 'passed')->exists();
        $authorizedGo = $this->tenantRows('release_decisions', $scope)
            ->where('decision', 'go')->where('status', 'authorized')->exists();

        return $this->document('release_readiness_overviews', $scope, [
            'role_scope' => $scope['role_scope'],
            'migration' => [
                'rehearsals' => $this->tenantRows('release_migration_rehearsals', $scope)->count(),
                'reconciled' => $this->tenantRows('release_migration_rehearsals', $scope)->where('status', 'reconciled')->count(),
                'blocking_items' => (int) ($this->tenantRows('release_migration_rehearsals', $scope)->sum('blocking_item_count') ?? 0),
            ],
            'assurance' => [
                'evidence_runs' => $this->tenantRows('release_evidence_runs', $scope)->count(),
                'passed_evidence_runs' => $this->tenantRows('release_evidence_runs', $scope)->where('status', 'passed')->count(),
                'passed_restore_drills' => $this->tenantRows('release_restore_drills', $scope)->where('status', 'passed')->count(),
            ],
            'uat' => [
                'required_cohorts' => 4,
                'signed_cohorts' => $signedCohorts,
                'blocking_defects' => (int) ($this->tenantRows('release_uat_signoffs', $scope)->sum('blocking_defect_count') ?? 0),
            ],
            'cutover' => [
                'candidates' => $this->tenantRows('release_candidates', $scope)->count(),
                'approved_candidates' => $this->tenantRows('release_candidates', $scope)->where('status', 'approved')->count(),
                'plans' => $this->tenantRows('release_cutover_plans', $scope)->count(),
                'go_decisions' => $this->tenantRows('release_decisions', $scope)->where('decision', 'go')->where('status', 'authorized')->count(),
            ],
            'runtime_gate' => [
                'laravel_postgresql_valkey' => $this->gateState($passedEvidence('runtime_acceptance')),
                'approved_data_reconciliation' => $this->gateState($reconciledMigration),
                'provider_and_device_acceptance' => $this->gateState($passedEvidence('provider_resilience')),
                'security_performance_accessibility' => $this->gateState(
                    $passedEvidence('cross_tenant_security') && $passedEvidence('performance') && $passedEvidence('accessibility'),
                ),
                'backup_restore_disaster_recovery' => $this->gateState($passedRestore),
                'authenticated_role_uat' => $this->gateState($signedCohorts === 4),
                'vps_cutover' => $this->gateState($authorizedGo),
            ],
            'evidence_boundary' => $this->evidenceBoundary(),
            'capabilities' => $this->capabilities($request),
        ]);
    }

    public function migrations(Request $request): JsonResponse
    {
        $scope = $this->scope($request, 'release.migrations.read');
        $rows = $this->tenantRows('release_migration_rehearsals', $scope)->select([
            'id', 'source_system', 'mapping_version', 'source_row_count', 'target_row_count',
            'control_count', 'passed_control_count', 'blocking_item_count', 'status', 'rehearsed_at', 'created_at',
        ])->orderByDesc('rehearsed_at')->limit(100)->get();

        return $this->document('release_migration_views', $scope, [
            'role_scope' => $scope['role_scope'], 'rehearsals' => $rows,
            'evidence_boundary' => $this->evidenceBoundary(), 'capabilities' => $this->capabilities($request),
        ]);
    }

    public function evidence(Request $request): JsonResponse
    {
        $scope = $this->scope($request, 'release.evidence.read');
        $rows = $this->tenantRows('release_evidence_runs', $scope)->select([
            'id', 'evidence_type', 'environment', 'scenario_count', 'passed_scenario_count',
            'critical_failure_count', 'foreign_tenant_access_count', 'p95_latency_ms', 'status', 'executed_at', 'created_at',
        ])->orderByDesc('executed_at')->limit(100)->get();

        return $this->document('release_evidence_views', $scope, [
            'role_scope' => $scope['role_scope'], 'runs' => $rows,
            'evidence_boundary' => $this->evidenceBoundary(), 'capabilities' => $this->capabilities($request),
        ]);
    }

    public function restores(Request $request): JsonResponse
    {
        $scope = $this->scope($request, 'release.restores.read');
        $rows = $this->tenantRows('release_restore_drills', $scope)->select([
            'id', 'measured_rpo_seconds', 'measured_rto_seconds', 'control_totals_match',
            'status', 'restored_at', 'created_at',
        ])->orderByDesc('restored_at')->limit(100)->get();

        return $this->document('release_restore_views', $scope, [
            'role_scope' => $scope['role_scope'], 'drills' => $rows,
            'evidence_boundary' => $this->evidenceBoundary(), 'capabilities' => $this->capabilities($request),
        ]);
    }

    public function uat(Request $request): JsonResponse
    {
        $scope = $this->scope($request, 'release.uat.read');
        $rows = $this->tenantRows('release_uat_signoffs', $scope)->select([
            'id', 'cohort', 'journey_count', 'passed_journey_count', 'blocking_defect_count',
            'status', 'signed_at', 'created_at',
        ])->orderBy('cohort')->get();

        return $this->document('release_uat_views', $scope, [
            'role_scope' => $scope['role_scope'], 'required_cohorts' => 4, 'signoffs' => $rows,
            'evidence_boundary' => $this->evidenceBoundary(), 'capabilities' => $this->capabilities($request),
        ]);
    }

    public function candidates(Request $request): JsonResponse
    {
        $scope = $this->scope($request, 'release.candidates.read');
        $rows = $this->tenantRows('release_candidates', $scope)->select([
            'id', 'release_migration_rehearsal_id', 'version', 'status',
            'evidence_expires_at', 'approved_at', 'created_at',
        ])->orderByDesc('created_at')->limit(100)->get();

        return $this->document('release_candidate_views', $scope, [
            'role_scope' => $scope['role_scope'], 'candidates' => $rows,
            'evidence_boundary' => $this->evidenceBoundary(), 'capabilities' => $this->capabilities($request),
        ]);
    }

    public function cutovers(Request $request): JsonResponse
    {
        $scope = $this->scope($request, 'release.cutovers.read');
        $plans = $this->tenantRows('release_cutover_plans', $scope)->select([
            'id', 'release_candidate_id', 'timezone', 'scheduled_at', 'read_only_window_minutes',
            'status', 'created_at',
        ])->orderByDesc('scheduled_at')->limit(100)->get();
        $planIds = $plans->pluck('id');
        $steps = $this->tenantRows('release_cutover_steps', $scope)->whereIn('release_cutover_plan_id', $planIds)->select([
            'id', 'release_cutover_plan_id', 'sequence', 'step_type', 'rollback_trigger', 'status', 'completed_at',
        ])->orderBy('release_cutover_plan_id')->orderBy('sequence')->get();
        $decisions = $this->tenantRows('release_decisions', $scope)->whereIn('release_cutover_plan_id', $planIds)->select([
            'id', 'release_candidate_id', 'release_cutover_plan_id', 'decision', 'reason_code', 'status', 'decided_at',
        ])->orderByDesc('decided_at')->get();

        return $this->document('release_cutover_views', $scope, [
            'role_scope' => $scope['role_scope'], 'plans' => $plans, 'steps' => $steps, 'decisions' => $decisions,
            'live_cutover_trigger_available' => false, 'evidence_boundary' => $this->evidenceBoundary(),
            'capabilities' => $this->capabilities($request),
        ]);
    }

    /** @return array<string,mixed> */
    private function scope(Request $request, string $ability): array
    {
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId();
        abort_unless(is_string($institutionId), 422, 'Institution context is required for release evidence access.');
        $portalIdentity = SisPortalIdentity::query()->where('institution_id', $institutionId)
            ->where('user_id', $request->user()->getKey())->where('status', 'active')->exists();
        abort_if($portalIdentity, 403, 'Student and guardian portal identities cannot enumerate release evidence.');
        $membership = TenantMembership::query()->where('tenant_id', $context->tenantId())
            ->where('user_id', $request->user()->getKey())->where('status', 'active')->first();
        abort_unless($membership !== null, 403, 'An active tenant membership is required for release evidence access.');
        Gate::forUser($request->user())->authorize($ability);

        return [
            'tenant_id' => $context->tenantId(), 'institution_id' => $institutionId,
            'role_scope' => Str::lower((string) $membership->role_key),
        ];
    }

    /** @param array<string,mixed> $scope */
    private function tenantRows(string $table, array $scope): Builder
    {
        return DB::table($table)->where('tenant_id', $scope['tenant_id']);
    }

    /** @return array<string,bool> */
    private function capabilities(Request $request): array
    {
        return collect([
            'record_migration_rehearsal' => 'release.migrations.record',
            'record_evidence_run' => 'release.evidence.record',
            'verify_restore_drill' => 'release.restore.verify',
            'sign_uat' => 'release.uat.sign',
            'prepare_candidate' => 'release.candidates.prepare',
            'prepare_cutover' => 'release.cutovers.prepare',
            'make_release_decision' => 'release.decisions.make',
        ])->mapWithKeys(fn (string $ability, string $key): array => [
            $key => Gate::forUser($request->user())->allows($ability),
        ])->all();
    }

    /** @return array<string,bool> */
    private function evidenceBoundary(): array
    {
        return [
            'source_or_artifact_checksums_disclosed' => false,
            'actor_identity_hashes_disclosed' => false,
            'backup_or_restore_references_disclosed' => false,
            'command_or_rollback_checksums_disclosed' => false,
            'uat_evidence_checksums_disclosed' => false,
            'provider_or_infrastructure_secrets_disclosed' => false,
        ];
    }

    private function gateState(bool $passed): string
    {
        return $passed ? 'passed' : 'pending_external';
    }

    /**
     * @param  array<string,mixed>  $scope
     * @param  array<string,mixed>  $attributes
     */
    private function document(string $type, array $scope, array $attributes): JsonResponse
    {
        return response()->json(['data' => [
            'type' => $type, 'id' => $scope['tenant_id'].':'.$scope['role_scope'], 'attributes' => $attributes,
        ]]);
    }
}
