<?php

namespace App\Http\Controllers\Api\V1\Mobile;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Identity\Models\TenantMembership;
use App\Domain\Mobile\Models\MobileDeviceInstallation;
use App\Domain\Sis\Models\SisPortalIdentity;
use App\Http\Controllers\Controller;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final class MobileQueryController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        $scope = $this->scope($request);
        $this->authorizeRead($request, $scope, 'mobile.overview.read');
        $installations = $this->installationQuery($scope);
        $installationIds = (clone $installations)->pluck('id');

        return $this->document('mobile_overviews', $scope, [
            'role_scope' => $scope['role_scope'],
            'installations' => [
                'active' => (clone $installations)->whereNull('revoked_at')->count(),
                'trusted' => (clone $installations)->whereNull('revoked_at')->where('trust_state', 'trusted')->count(),
                'limited' => (clone $installations)->whereNull('revoked_at')->where('trust_state', 'limited')->count(),
                'revoked' => (clone $installations)->whereNotNull('revoked_at')->count(),
            ],
            'sync' => [
                'queued_commands' => $this->related('mobile_sync_commands', $scope, $installationIds)->where('status', 'queued')->count(),
                'conflicted_commands' => $this->related('mobile_sync_commands', $scope, $installationIds)->where('status', 'conflict')->count(),
                'latest_server_sequence' => (int) ($this->related('mobile_sync_checkpoints', $scope, $installationIds)->max('to_server_sequence') ?? 0),
            ],
            'delivery' => [
                'active_push_subscriptions' => $this->related('mobile_push_subscriptions', $scope, $installationIds)->where('status', 'active')->count(),
                'pending_handoffs' => $this->related('mobile_deep_link_handoffs', $scope, $installationIds)->where('status', 'pending')->count(),
                'quarantined_media' => $this->related('mobile_media_uploads', $scope, $installationIds)->where('status', 'quarantined')->count(),
                'queued_background_jobs' => $this->related('mobile_background_jobs', $scope, $installationIds)->where('status', 'queued')->count(),
            ],
            'journeys' => [
                'accepted' => $this->journeyQuery($scope)->where('status', 'source_accepted')->count(),
                'runtime_verified' => $this->journeyQuery($scope)->where('status', 'runtime_verified')->count(),
            ],
            'capabilities' => $this->capabilities($request),
            'privacy_boundary' => $this->privacyBoundary(),
        ]);
    }

    public function installations(Request $request): JsonResponse
    {
        $scope = $this->scope($request);
        $this->authorizeRead($request, $scope, 'mobile.installations.read');
        $rows = $this->installationQuery($scope)->select([
            'id', 'platform', 'app_version', 'os_version', 'attestation_status', 'trust_state',
            'last_seen_at', 'revoked_at', 'created_at',
        ])->orderByDesc('last_seen_at')->limit(25)->get();

        return $this->document('mobile_installation_views', $scope, [
            'role_scope' => $scope['role_scope'],
            'installations' => $rows,
            'device_boundary' => [
                'device_reference_disclosed' => false,
                'public_key_hash_disclosed' => false,
                'attestation_evidence_disclosed' => false,
                'session_token_hashes_disclosed' => false,
            ],
            'capabilities' => $this->capabilities($request),
        ]);
    }

    public function syncState(Request $request, MobileDeviceInstallation $installation): JsonResponse
    {
        $scope = $this->scope($request);
        $this->authorizeRead($request, $scope, 'mobile.sync.read');
        $this->assertOwnedInstallation($scope, $installation);
        $checkpoint = DB::table('mobile_sync_checkpoints')->where('tenant_id', $scope['tenant_id'])
            ->where('mobile_device_installation_id', $installation->getKey())
            ->select(['id', 'from_server_sequence', 'to_server_sequence', 'collections', 'change_count', 'pulled_at', 'acknowledged_at'])
            ->orderByDesc('to_server_sequence')->first();
        $commands = DB::table('mobile_sync_commands')->where('tenant_id', $scope['tenant_id'])
            ->where('mobile_device_installation_id', $installation->getKey())
            ->select(['id', 'command_type', 'expected_version', 'status', 'server_sequence', 'rejection_code', 'occurred_at', 'applied_at'])
            ->orderByDesc('occurred_at')->limit(100)->get();
        $bundles = DB::table('mobile_offline_bundles')->where('tenant_id', $scope['tenant_id'])
            ->where('mobile_device_installation_id', $installation->getKey())
            ->select(['id', 'role_scope', 'collections', 'from_server_sequence', 'to_server_sequence', 'byte_size', 'status', 'generated_at', 'expires_at', 'downloaded_at'])
            ->orderByDesc('generated_at')->limit(25)->get();

        return $this->installationDocument('mobile_sync_state_views', $scope, $installation, [
            'checkpoint' => $checkpoint === null ? null : $this->jsonFields((array) $checkpoint, ['collections']),
            'commands' => $commands,
            'offline_bundles' => $bundles->map(fn (object $row): array => $this->jsonFields((array) $row, ['collections']))->values(),
            'sync_boundary' => [
                'idempotency_keys_disclosed' => false,
                'aggregate_references_disclosed' => false,
                'payload_checksums_disclosed' => false,
                'encryption_key_references_disclosed' => false,
            ],
        ]);
    }

    public function pushState(Request $request, MobileDeviceInstallation $installation): JsonResponse
    {
        $scope = $this->scope($request);
        $this->authorizeRead($request, $scope, 'mobile.push.read');
        $this->assertOwnedInstallation($scope, $installation);
        $rows = DB::table('mobile_push_subscriptions')->where('tenant_id', $scope['tenant_id'])
            ->where('mobile_device_installation_id', $installation->getKey())
            ->select(['id', 'provider', 'consent_basis', 'locale', 'quiet_hours_start', 'quiet_hours_end', 'status', 'verified_at', 'revoked_at', 'created_at'])
            ->orderByDesc('created_at')->limit(25)->get();

        return $this->installationDocument('mobile_push_state_views', $scope, $installation, [
            'subscriptions' => $rows,
            'push_boundary' => [
                'raw_token_disclosed' => false,
                'token_reference_hash_disclosed' => false,
                'secret_reference_disclosed' => false,
                'recipient_destination_disclosed' => false,
            ],
        ]);
    }

    public function handoffsMedia(Request $request, MobileDeviceInstallation $installation): JsonResponse
    {
        $scope = $this->scope($request);
        $this->authorizeRead($request, $scope, 'mobile.handoffs.read');
        $this->assertOwnedInstallation($scope, $installation);
        $handoffs = DB::table('mobile_deep_link_handoffs')->where('tenant_id', $scope['tenant_id'])
            ->where('mobile_device_installation_id', $installation->getKey())
            ->select(['id', 'route_name', 'truth_source', 'status', 'expires_at', 'consumed_at', 'created_at'])
            ->orderByDesc('created_at')->limit(50)->get();
        $media = DB::table('mobile_media_uploads')->where('tenant_id', $scope['tenant_id'])
            ->where('mobile_device_installation_id', $installation->getKey())
            ->select(['id', 'purpose', 'mime_type', 'byte_size', 'scan_status', 'status', 'expires_at', 'released_at', 'created_at'])
            ->orderByDesc('created_at')->limit(50)->get();
        $jobs = DB::table('mobile_background_jobs')->where('tenant_id', $scope['tenant_id'])
            ->where('mobile_device_installation_id', $installation->getKey())
            ->select(['id', 'task_type', 'network_constraint', 'attempt_count', 'status', 'scheduled_at', 'expires_at', 'completed_at'])
            ->orderByDesc('scheduled_at')->limit(50)->get();

        return $this->installationDocument('mobile_handoff_media_views', $scope, $installation, [
            'handoffs' => $handoffs,
            'media_uploads' => $media,
            'background_jobs' => $jobs,
            'content_boundary' => [
                'subject_reference_disclosed' => false,
                'request_or_event_hash_disclosed' => false,
                'owner_reference_disclosed' => false,
                'content_checksum_disclosed' => false,
                'storage_reference_disclosed' => false,
                'job_payload_checksum_disclosed' => false,
            ],
        ]);
    }

    public function journeys(Request $request): JsonResponse
    {
        $scope = $this->scope($request);
        $this->authorizeRead($request, $scope, 'mobile.journeys.read');
        $rows = $this->journeyQuery($scope)->select([
            'id', 'journey_group', 'role_scope', 'legacy_screen_count', 'api_operation_count',
            'offline_policy', 'locales', 'accessibility_status', 'status', 'updated_at',
        ])->orderBy('journey_group')->orderBy('role_scope')->get()
            ->map(fn (object $row): array => $this->jsonFields((array) $row, ['locales']))->values();

        return $this->document('mobile_journey_views', $scope, [
            'role_scope' => $scope['role_scope'],
            'journeys' => $rows,
            'evidence_boundary' => ['evidence_checksum_disclosed' => false],
        ]);
    }

    public function releaseReadiness(Request $request): JsonResponse
    {
        $scope = $this->scope($request);
        abort_if($scope['portal_scoped'], 403, 'Portal identities cannot enumerate mobile release evidence.');
        Gate::forUser($request->user())->authorize('mobile.releases.read');
        $rows = DB::table('mobile_release_artifacts')->where('tenant_id', $scope['tenant_id'])
            ->select(['id', 'platform', 'build_version', 'status', 'approved_at', 'created_at', 'updated_at'])
            ->orderByDesc('created_at')->limit(50)->get();

        return $this->document('mobile_release_readiness_views', $scope, [
            'role_scope' => $scope['role_scope'],
            'artifacts' => $rows,
            'runtime_gate' => [
                'device_execution' => 'pending_external',
                'platform_signing' => 'pending_external',
                'store_review' => 'pending_external',
                'provider_fixtures' => 'pending_external',
            ],
            'evidence_boundary' => [
                'source_checksum_disclosed' => false,
                'signing_identity_disclosed' => false,
                'privacy_manifest_checksum_disclosed' => false,
                'sbom_checksum_disclosed' => false,
                'accessibility_report_checksum_disclosed' => false,
                'actor_hashes_disclosed' => false,
            ],
            'capabilities' => [
                'prepare_release' => Gate::forUser($request->user())->allows('mobile.releases.prepare'),
                'approve_release' => Gate::forUser($request->user())->allows('mobile.releases.approve'),
            ],
        ]);
    }

    /** @return array<string,mixed> */
    private function scope(Request $request): array
    {
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId();
        $campusId = $context->campusId();
        abort_unless(is_string($institutionId), 422, 'Institution context is required.');
        abort_unless(is_string($campusId), 422, 'Campus context is required.');
        $identity = SisPortalIdentity::query()->where('institution_id', $institutionId)
            ->where('user_id', $request->user()->getKey())->where('status', 'active')->first();
        $membership = TenantMembership::query()->where('tenant_id', $context->tenantId())
            ->where('user_id', $request->user()->getKey())->where('status', 'active')->first();
        abort_unless($identity !== null || $membership !== null, 403, 'An active portal identity or tenant membership is required.');
        $roleKey = $membership instanceof TenantMembership ? Str::lower((string) $membership->role_key) : '';
        $roleScope = $identity instanceof SisPortalIdentity
            ? (string) $identity->role_type
            : (Str::contains($roleKey, 'teacher') ? 'teacher' : 'institution');

        return [
            'tenant_id' => $context->tenantId(),
            'institution_id' => $institutionId,
            'campus_id' => $campusId,
            'user_id' => (string) $request->user()->getKey(),
            'portal_scoped' => $identity !== null,
            'role_scope' => $roleScope,
        ];
    }

    /** @param array<string,mixed> $scope */
    private function authorizeRead(Request $request, array $scope, string $ability): void
    {
        Gate::forUser($request->user())->authorize($scope['portal_scoped'] ? 'sis.portal.self' : $ability);
    }

    /** @param array<string,mixed> $scope */
    private function installationQuery(array $scope): Builder
    {
        return DB::table('mobile_device_installations')->where('tenant_id', $scope['tenant_id'])
            ->where('institution_id', $scope['institution_id'])->where('user_id', $scope['user_id'])
            ->where(fn (Builder $query) => $query->whereNull('campus_id')->orWhere('campus_id', $scope['campus_id']));
    }

    /** @param array<string,mixed> $scope */
    private function related(string $table, array $scope, mixed $installationIds): Builder
    {
        return DB::table($table)->where('tenant_id', $scope['tenant_id'])->whereIn('mobile_device_installation_id', $installationIds);
    }

    /** @param array<string,mixed> $scope */
    private function journeyQuery(array $scope): Builder
    {
        return DB::table('mobile_journey_acceptances')->where('tenant_id', $scope['tenant_id'])
            ->when($scope['role_scope'] !== 'institution', fn (Builder $query) => $query->where('role_scope', $scope['role_scope']));
    }

    /** @param array<string,mixed> $scope */
    private function assertOwnedInstallation(array $scope, MobileDeviceInstallation $installation): void
    {
        abort_unless(
            (string) $installation->tenant_id === (string) $scope['tenant_id']
            && (string) $installation->institution_id === (string) $scope['institution_id']
            && (string) $installation->user_id === (string) $scope['user_id']
            && ($installation->campus_id === null || (string) $installation->campus_id === (string) $scope['campus_id']),
            403,
            'A user may read only their own mobile installation in the selected institution and campus.',
        );
    }

    /** @return array<string,bool> */
    private function capabilities(Request $request): array
    {
        return collect([
            'register_installation' => 'mobile.devices.register',
            'revoke_installation' => 'mobile.devices.revoke',
            'bootstrap' => 'mobile.bootstrap.read',
            'pull_sync' => 'mobile.sync.pull',
            'queue_commands' => 'mobile.sync.commands',
            'manage_push' => 'mobile.push.manage',
            'create_handoff' => 'mobile.deep-links.create',
            'create_media' => 'mobile.media.create',
            'queue_background_job' => 'mobile.background-jobs.create',
            'prepare_release' => 'mobile.releases.prepare',
        ])->mapWithKeys(fn (string $ability, string $key): array => [$key => Gate::forUser($request->user())->allows($ability)])->all();
    }

    /** @return array<string,bool> */
    private function privacyBoundary(): array
    {
        return [
            'direct_identity_disclosed' => false,
            'device_identifiers_disclosed' => false,
            'session_secrets_disclosed' => false,
            'push_tokens_disclosed' => false,
            'content_or_storage_references_disclosed' => false,
            'release_evidence_hashes_disclosed' => false,
        ];
    }

    /**
     * @param  array<string,mixed>  $scope
     * @param  array<string,mixed>  $attributes
     */
    private function document(string $type, array $scope, array $attributes): JsonResponse
    {
        return response()->json(['data' => [
            'type' => $type,
            'id' => $scope['institution_id'].':'.$scope['campus_id'].':'.$scope['role_scope'],
            'attributes' => $attributes,
        ]]);
    }

    /**
     * @param  array<string,mixed>  $scope
     * @param  array<string,mixed>  $attributes
     */
    private function installationDocument(string $type, array $scope, MobileDeviceInstallation $installation, array $attributes): JsonResponse
    {
        return response()->json(['data' => [
            'type' => $type,
            'id' => (string) $installation->getKey(),
            'attributes' => ['role_scope' => $scope['role_scope'], ...$attributes],
        ]]);
    }

    /**
     * @param  array<string,mixed>  $row
     * @param  list<string>  $fields
     * @return array<string,mixed>
     */
    private function jsonFields(array $row, array $fields): array
    {
        foreach ($fields as $field) {
            if (is_string($row[$field] ?? null)) {
                $row[$field] = json_decode($row[$field], true) ?: [];
            }
        }

        return $row;
    }
}
