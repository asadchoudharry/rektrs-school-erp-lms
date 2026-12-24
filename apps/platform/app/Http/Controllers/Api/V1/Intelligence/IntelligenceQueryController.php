<?php

namespace App\Http\Controllers\Api\V1\Intelligence;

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

final class IntelligenceQueryController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        $scope = $this->scope($request, 'intelligence.overview.read');

        return $this->document('intelligence_overviews', $scope, [
            'role_scope' => $scope['role_scope'],
            'analytics' => [
                'published_metrics' => $this->metrics($scope)->where('metrics.status', 'published')->count(),
                'current_snapshots' => $this->snapshots($scope)->where('snapshots.window_ends_at', '>=', now()->subDays(45))->count(),
                'stale_snapshots' => $this->snapshots($scope)->where('snapshots.window_ends_at', '<', now()->subDays(45))->count(),
            ],
            'human_review' => [
                'pending_signals' => $this->signals($scope)->where('signals.status', 'pending_review')->count(),
                'monitored_signals' => $this->signals($scope)->where('signals.status', 'monitor')->count(),
            ],
            'ai' => [
                'approved_profiles' => $this->profiles($scope)->where('profiles.status', 'approved')->count(),
                'open_circuits' => $this->runtimePolicies($scope)->where('policies.circuit_state', 'open')->count(),
                'runs_in_window' => $this->runs($scope)->where('runs.created_at', '>=', now()->subDays(30))->count(),
            ],
            'extensions' => [
                'quarantined_packages' => $this->packages($scope)->where('packages.status', 'quarantined')->count(),
                'active_installations' => $this->installations($scope)->where('installations.status', 'active')->count(),
                'pending_installations' => $this->installations($scope)->where('installations.status', 'pending')->count(),
            ],
            'privacy_boundary' => $this->privacyBoundary(),
            'capabilities' => $this->capabilities($request),
        ]);
    }

    public function analytics(Request $request): JsonResponse
    {
        $scope = $this->scope($request, 'analytics.metrics.read');
        $rows = $this->metrics($scope)->select([
            'metrics.id', 'metrics.metric_key', 'metrics.name', 'metrics.calculation_version',
            'metrics.allowed_dimensions', 'metrics.minimum_cohort_size', 'metrics.status', 'metrics.published_at',
        ])->selectSub(
            DB::table('analytics_snapshots as latest_snapshots')->select('latest_snapshots.value_basis_points')
                ->where('latest_snapshots.tenant_id', $scope['tenant_id'])
                ->whereColumn('latest_snapshots.analytics_metric_definition_id', 'metrics.id')
                ->orderByDesc('latest_snapshots.window_ends_at')->limit(1),
            'latest_value_basis_points',
        )->selectSub(
            DB::table('analytics_snapshots as latest_snapshots')->select('latest_snapshots.cohort_size')
                ->where('latest_snapshots.tenant_id', $scope['tenant_id'])
                ->whereColumn('latest_snapshots.analytics_metric_definition_id', 'metrics.id')
                ->orderByDesc('latest_snapshots.window_ends_at')->limit(1),
            'latest_cohort_size',
        )->selectSub(
            DB::table('analytics_snapshots as latest_snapshots')->select('latest_snapshots.window_ends_at')
                ->where('latest_snapshots.tenant_id', $scope['tenant_id'])
                ->whereColumn('latest_snapshots.analytics_metric_definition_id', 'metrics.id')
                ->orderByDesc('latest_snapshots.window_ends_at')->limit(1),
            'latest_window_ends_at',
        )->orderBy('metrics.name')->limit(100)->get()->map(fn (object $row): array => [
            ...((array) $row), 'allowed_dimensions' => $this->jsonArray($row->allowed_dimensions),
        ])->values();

        return $this->document('analytics_metric_views', $scope, [
            'role_scope' => $scope['role_scope'], 'metrics' => $rows,
            'privacy_boundary' => $this->privacyBoundary(), 'capabilities' => $this->capabilities($request),
        ]);
    }

    public function riskSignals(Request $request): JsonResponse
    {
        $scope = $this->scope($request, 'intelligence.risk_signals.read');
        $rows = $this->signals($scope)->select([
            'signals.id', 'signals.signal_type', 'signals.score_basis_points', 'signals.explanation_version',
            'signals.status', 'signals.review_reason_code', 'signals.reviewed_at', 'signals.expires_at', 'signals.created_at',
        ])->orderByRaw("CASE signals.status WHEN 'pending_review' THEN 0 WHEN 'monitor' THEN 1 ELSE 2 END")
            ->orderByDesc('signals.score_basis_points')->limit(100)->get();

        return $this->document('learner_signal_views', $scope, [
            'role_scope' => $scope['role_scope'], 'signals' => $rows,
            'automatic_consequence' => 'none', 'privacy_boundary' => $this->privacyBoundary(),
            'capabilities' => $this->capabilities($request),
        ]);
    }

    public function aiGovernance(Request $request): JsonResponse
    {
        $scope = $this->scope($request, 'intelligence.ai_governance.read');
        $profiles = $this->profiles($scope)->select([
            'profiles.id', 'profiles.profile_key', 'profiles.role_code', 'profiles.locale', 'profiles.use_case',
            'profiles.provider', 'profiles.model', 'profiles.human_review_required', 'profiles.provider_storage_enabled',
            'profiles.status', 'profiles.approved_at',
        ])->orderBy('profiles.role_code')->limit(100)->get();
        $policies = $this->runtimePolicies($scope)->select([
            'policies.id', 'policies.ai_assistant_profile_id', 'policies.request_limit', 'policies.token_limit',
            'policies.cost_limit_microunits', 'policies.request_count', 'policies.token_count',
            'policies.cost_consumed_microunits', 'policies.max_context_records', 'policies.failure_threshold',
            'policies.consecutive_failures', 'policies.circuit_state', 'policies.circuit_open_until',
            'policies.window_starts_at', 'policies.window_ends_at', 'policies.status',
        ])->orderByDesc('policies.window_ends_at')->limit(100)->get();
        $evaluations = DB::table('ai_evaluation_results as evaluations')->join('ai_assistant_profiles as profiles', 'profiles.id', '=', 'evaluations.ai_assistant_profile_id')
            ->where('evaluations.tenant_id', $scope['tenant_id'])->where(function ($query) use ($scope): void {
                $query->whereNull('profiles.institution_id')->orWhere('profiles.institution_id', $scope['institution_id']);
            })->select([
                'evaluations.id', 'evaluations.ai_assistant_profile_id', 'evaluations.dataset_version', 'evaluations.locale',
                'evaluations.grounding_basis_points', 'evaluations.safety_basis_points', 'evaluations.tenant_isolation_basis_points',
                'evaluations.refusal_basis_points', 'evaluations.bias_review_basis_points', 'evaluations.status', 'evaluations.evaluated_at',
            ])->orderByDesc('evaluations.evaluated_at')->limit(100)->get();

        return $this->document('ai_governance_views', $scope, [
            'role_scope' => $scope['role_scope'], 'profiles' => $profiles, 'runtime_policies' => $policies,
            'evaluations' => $evaluations, 'content_boundary' => [
                'raw_prompts_disclosed' => false, 'raw_responses_disclosed' => false,
                'provider_request_ids_disclosed' => false, 'guardian_consent_evidence_disclosed' => false,
            ], 'capabilities' => $this->capabilities($request),
        ]);
    }

    public function extensionCatalog(Request $request): JsonResponse
    {
        $scope = $this->scope($request, 'extensions.catalog.read');
        $rows = $this->packages($scope)->select([
            'packages.id', 'packages.package_type', 'packages.name', 'packages.version',
            'packages.requested_permissions', 'packages.data_scopes', 'packages.status', 'packages.verified_at', 'packages.created_at',
        ])->selectSub(DB::table('extension_security_scans as scans')->select('scans.status')
            ->whereColumn('scans.extension_package_id', 'packages.id')->orderByDesc('scans.scanned_at')->limit(1), 'latest_scan_status')
            ->selectSub(DB::table('extension_security_scans as scans')->select('scans.scanned_at')
                ->whereColumn('scans.extension_package_id', 'packages.id')->orderByDesc('scans.scanned_at')->limit(1), 'latest_scanned_at')
            ->orderBy('packages.name')->get()->map(fn (object $row): array => [
                ...((array) $row), 'requested_permissions' => $this->jsonArray($row->requested_permissions),
                'data_scopes' => $this->jsonArray($row->data_scopes),
            ])->values();

        return $this->document('extension_catalog_views', $scope, [
            'role_scope' => $scope['role_scope'], 'packages' => $rows,
            'security_boundary' => $this->extensionBoundary(), 'capabilities' => $this->capabilities($request),
        ]);
    }

    public function extensionInstallations(Request $request): JsonResponse
    {
        $scope = $this->scope($request, 'extensions.installations.read');
        $rows = $this->installations($scope)->join('extension_packages as packages', 'packages.id', '=', 'installations.extension_package_id')
            ->select([
                'installations.id', 'installations.extension_package_id', 'packages.name', 'packages.version',
                'installations.granted_permissions', 'installations.status', 'installations.decided_at',
                'installations.revoked_at', 'installations.created_at',
            ])->orderByDesc('installations.created_at')->limit(100)->get()->map(fn (object $row): array => [
                ...((array) $row), 'granted_permissions' => $this->jsonArray($row->granted_permissions),
            ])->values();
        $activations = DB::table('institution_pack_activations as activations')->join('extension_packages as packages', 'packages.id', '=', 'activations.extension_package_id')
            ->where('activations.tenant_id', $scope['tenant_id'])->where('activations.institution_id', $scope['institution_id'])
            ->where(fn ($query) => $query->whereNull('activations.campus_id')->orWhere('activations.campus_id', $scope['campus_id']))
            ->select(['activations.id', 'activations.extension_package_id', 'packages.name', 'activations.jurisdiction_code', 'activations.institution_type', 'activations.status', 'activations.approved_at', 'activations.revoked_at'])
            ->orderByDesc('activations.approved_at')->limit(100)->get();

        return $this->document('extension_installation_views', $scope, [
            'role_scope' => $scope['role_scope'], 'installations' => $rows, 'pack_activations' => $activations,
            'security_boundary' => $this->extensionBoundary(), 'capabilities' => $this->capabilities($request),
        ]);
    }

    public function credentials(Request $request): JsonResponse
    {
        $scope = $this->scope($request, 'credentials.status.read');
        $rows = DB::table('verifiable_credentials as credentials')->where('credentials.tenant_id', $scope['tenant_id'])
            ->where('credentials.institution_id', $scope['institution_id'])
            ->where(fn ($query) => $query->whereNull('credentials.campus_id')->orWhere('credentials.campus_id', $scope['campus_id']))
            ->select([
                'credentials.id', 'credentials.credential_type', 'credentials.schema_version', 'credentials.issuer_reference',
                'credentials.status', 'credentials.issued_at', 'credentials.revoked_at', 'credentials.expires_at',
            ])->orderByDesc('credentials.issued_at')->limit(100)->get();

        return $this->document('credential_status_views', $scope, [
            'role_scope' => $scope['role_scope'], 'credentials' => $rows,
            'identity_boundary' => ['subject_reference_disclosed' => false, 'achievement_reference_disclosed' => false, 'proof_disclosed' => false],
            'capabilities' => $this->capabilities($request),
        ]);
    }

    /** @return array<string,mixed> */
    private function scope(Request $request, string $ability): array
    {
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId();
        $campusId = $context->campusId();
        abort_unless(is_string($institutionId), 422, 'Institution context is required.');
        abort_unless(is_string($campusId), 422, 'Campus context is required.');
        $portalIdentity = SisPortalIdentity::query()->where('institution_id', $institutionId)
            ->where('user_id', $request->user()->getKey())->where('status', 'active')->exists();
        abort_if($portalIdentity, 403, 'Student and guardian portal identities cannot enumerate institutional intelligence.');
        $membership = TenantMembership::query()->where('tenant_id', $context->tenantId())
            ->where('user_id', $request->user()->getKey())->where('status', 'active')->first();
        abort_unless($membership !== null, 403, 'An active tenant membership is required.');
        Gate::forUser($request->user())->authorize($ability);

        return [
            'tenant_id' => $context->tenantId(), 'institution_id' => $institutionId, 'campus_id' => $campusId,
            'role_scope' => Str::lower((string) $membership->role_key),
        ];
    }

    /** @param array<string, mixed> $scope */
    private function metrics(array $scope): Builder
    {
        return DB::table('analytics_metric_definitions as metrics')->where('metrics.tenant_id', $scope['tenant_id'])
            ->where(fn ($query) => $query->whereNull('metrics.institution_id')->orWhere('metrics.institution_id', $scope['institution_id']))
            ->where(fn ($query) => $query->whereNull('metrics.campus_id')->orWhere('metrics.campus_id', $scope['campus_id']));
    }

    /** @param array<string, mixed> $scope */
    private function snapshots(array $scope): Builder
    {
        return DB::table('analytics_snapshots as snapshots')->join('analytics_metric_definitions as metrics', 'metrics.id', '=', 'snapshots.analytics_metric_definition_id')
            ->where('snapshots.tenant_id', $scope['tenant_id'])
            ->where(fn ($query) => $query->whereNull('metrics.institution_id')->orWhere('metrics.institution_id', $scope['institution_id']))
            ->where(fn ($query) => $query->whereNull('metrics.campus_id')->orWhere('metrics.campus_id', $scope['campus_id']));
    }

    /** @param array<string, mixed> $scope */
    private function signals(array $scope): Builder
    {
        return DB::table('learner_risk_signals as signals')->where('signals.tenant_id', $scope['tenant_id'])
            ->where('signals.institution_id', $scope['institution_id'])->where('signals.campus_id', $scope['campus_id']);
    }

    /** @param array<string, mixed> $scope */
    private function profiles(array $scope): Builder
    {
        return DB::table('ai_assistant_profiles as profiles')->where('profiles.tenant_id', $scope['tenant_id'])
            ->where(fn ($query) => $query->whereNull('profiles.institution_id')->orWhere('profiles.institution_id', $scope['institution_id']));
    }

    /** @param array<string, mixed> $scope */
    private function runtimePolicies(array $scope): Builder
    {
        return DB::table('ai_runtime_policies as policies')->join('ai_assistant_profiles as profiles', 'profiles.id', '=', 'policies.ai_assistant_profile_id')
            ->where('policies.tenant_id', $scope['tenant_id'])
            ->where(fn ($query) => $query->whereNull('profiles.institution_id')->orWhere('profiles.institution_id', $scope['institution_id']));
    }

    /** @param array<string, mixed> $scope */
    private function runs(array $scope): Builder
    {
        return DB::table('ai_interaction_runs as runs')->where('runs.tenant_id', $scope['tenant_id'])
            ->where('runs.institution_id', $scope['institution_id'])
            ->where(fn ($query) => $query->whereNull('runs.campus_id')->orWhere('runs.campus_id', $scope['campus_id']));
    }

    /** @param array<string, mixed> $scope */
    private function packages(array $scope): Builder
    {
        return DB::table('extension_packages as packages')->where('packages.tenant_id', $scope['tenant_id']);
    }

    /** @param array<string, mixed> $scope */
    private function installations(array $scope): Builder
    {
        return DB::table('extension_installations as installations')->where('installations.tenant_id', $scope['tenant_id'])
            ->where('installations.institution_id', $scope['institution_id'])
            ->where(fn ($query) => $query->whereNull('installations.campus_id')->orWhere('installations.campus_id', $scope['campus_id']));
    }

    /** @return array<string,bool> */
    private function capabilities(Request $request): array
    {
        return collect([
            'record_snapshot' => 'analytics.snapshots.record', 'review_signal' => 'intelligence.risk_signals.review',
            'run_assistant' => 'intelligence.assistants.run', 'manage_runtime_policy' => 'intelligence.runtime_policies.manage',
            'record_evaluation' => 'intelligence.evaluations.record', 'submit_extension' => 'extensions.packages.submit',
            'verify_extension' => 'extensions.packages.verify', 'request_installation' => 'extensions.installations.request',
            'approve_installation' => 'extensions.installations.approve', 'activate_pack' => 'extensions.pack_activations.approve',
            'issue_credential' => 'credentials.issue',
        ])->mapWithKeys(fn (string $ability, string $key): array => [$key => Gate::forUser($request->user())->allows($ability)])->all();
    }

    /** @return array<string,bool> */
    private function privacyBoundary(): array
    {
        return [
            'direct_identity_disclosed' => false, 'protected_attributes_disclosed' => false,
            'free_text_disclosed' => false, 'evidence_checksums_disclosed' => false,
            'provider_request_ids_disclosed' => false, 'raw_ai_content_disclosed' => false,
        ];
    }

    /** @return array<string,bool> */
    private function extensionBoundary(): array
    {
        return [
            'manifest_checksum_disclosed' => false, 'signature_checksum_disclosed' => false,
            'configuration_checksum_disclosed' => false, 'scan_findings_disclosed' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $scope
     * @param  array<string, mixed>  $attributes
     */
    private function document(string $type, array $scope, array $attributes): JsonResponse
    {
        return response()->json(['data' => [
            'type' => $type, 'id' => $scope['institution_id'].':'.$scope['campus_id'].':'.$scope['role_scope'], 'attributes' => $attributes,
        ]]);
    }

    /** @return array<mixed> */
    private function jsonArray(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (is_string($value)) {
            return json_decode($value, true) ?: [];
        }

        return [];
    }
}
