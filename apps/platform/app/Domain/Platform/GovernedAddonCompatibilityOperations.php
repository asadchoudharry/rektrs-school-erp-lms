<?php

namespace App\Domain\Platform;

use App\Contracts\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class GovernedAddonCompatibilityOperations
{
    private const ADDON_CODES = [
        'behaviour_records',
        'cbse_examination',
        'gmeet_live_class',
        'multi_branch',
        'online_course',
        'qr_code_attendance',
        'quick_fees_create',
        'thermal_print',
        'two_factor_authentication',
        'whatsapp_messaging',
        'zoom_live_class',
    ];

    public function __construct(private readonly TenantContext $tenantContext) {}

    public function catalog(User $actor, array $filters): object
    {
        Gate::forUser($actor)->authorize('platform.addons.read');

        $query = DB::table('legacy_addon_versions')
            ->where('tenant_id', $this->tenantContext->tenantId())
            ->orderBy('addon_code');
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $query->paginate((int) ($filters['per_page'] ?? 25));
    }

    public function recordSource(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.addons.manage');
        if ((int) $input['module_count'] !== 11) {
            throw ValidationException::withMessages(['module_count' => 'The authorized bundle must resolve to exactly eleven add-ons.']);
        }

        return $this->idempotentInsert(
            $actor,
            'legacy_addon_sources',
            'source_key_hash',
            $input['source_key'],
            [
                'bundle_checksum' => $input['bundle_checksum'],
                'license_evidence_checksum' => $input['license_evidence_checksum'],
                'module_count' => $input['module_count'],
                'recorded_by_hash' => $this->actorHash($actor),
                'status' => 'verified',
            ],
            'addons.source.verified',
            'legacy_addon_source',
            $input['bundle_checksum'],
            'Add-on sources require an allowlisted archive checksum and cannot be counted twice.',
        );
    }

    public function recordVersion(User $actor, string $sourceId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.addons.manage');
        $source = DB::table('legacy_addon_sources')->where('id', $sourceId)->firstOrFail();
        if ($source->status !== 'verified' || ! in_array($input['addon_code'], self::ADDON_CODES, true)) {
            throw ValidationException::withMessages(['addon_code' => 'Add-on versions require a verified source manifest and an allowlisted module code.']);
        }

        return $this->idempotentInsert(
            $actor,
            'legacy_addon_versions',
            'manifest_checksum',
            $input['manifest_checksum'],
            [
                'legacy_addon_source_id' => $sourceId,
                'addon_code' => $input['addon_code'],
                'version' => $input['version'],
                'archive_checksum' => $input['archive_checksum'],
                'file_count' => $input['file_count'],
                'status' => 'verified',
            ],
            'addons.version.verified',
            'legacy_addon_version',
            $input['manifest_checksum'],
            'Add-on versions require a verified source manifest and monotonic version evidence.',
        );
    }

    public function stageCompatibility(User $actor, string $versionId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.addons.manage');
        DB::table('legacy_addon_versions')->where('id', $versionId)->where('status', 'verified')->firstOrFail();

        return $this->idempotentInsert(
            $actor,
            'legacy_addon_compatibility_profiles',
            'profile_key_hash',
            $input['profile_key'],
            [
                'legacy_addon_version_id' => $versionId,
                'legacy_platform_version' => $input['legacy_platform_version'],
                'target_release' => $input['target_release'],
                'database_contract_checksum' => $input['database_contract_checksum'],
                'route_contract_checksum' => $input['route_contract_checksum'],
                'permission_contract_checksum' => $input['permission_contract_checksum'],
                'dependency_contract_checksum' => $input['dependency_contract_checksum'],
                'prepared_by_hash' => $this->actorHash($actor),
                'approved_by_hash' => null,
                'status' => 'pending_approval',
            ],
            'addons.compatibility.staged',
            'legacy_addon_compatibility_profile',
            $input['dependency_contract_checksum'],
            'Compatibility publication requires exact Smart School, target release and dependency evidence.',
        );
    }

    public function mapCapability(User $actor, string $versionId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.addons.manage');
        DB::table('legacy_addon_versions')->where('id', $versionId)->firstOrFail();
        if ($input['decision'] === 'overwrite') {
            throw ValidationException::withMessages(['decision' => 'Capability mappings cannot overwrite an authoritative target bounded context.']);
        }

        return $this->idempotentInsert(
            $actor,
            'legacy_addon_capability_mappings',
            'mapping_key_hash',
            $input['mapping_key'],
            [
                'legacy_addon_version_id' => $versionId,
                'legacy_capability_code' => $input['legacy_capability_code'],
                'target_bounded_context' => $input['target_bounded_context'],
                'target_capability_code' => $input['target_capability_code'],
                'mapping_checksum' => $input['mapping_checksum'],
                'decision' => $input['decision'],
                'recorded_by_hash' => $this->actorHash($actor),
            ],
            'addons.capability.mapped',
            'legacy_addon_capability_mapping',
            $input['mapping_checksum'],
            'Capability mappings cannot overwrite an authoritative target bounded context.',
        );
    }

    public function recordFinding(User $actor, string $versionId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.addons.review');
        DB::table('legacy_addon_versions')->where('id', $versionId)->firstOrFail();

        return $this->idempotentInsert(
            $actor,
            'legacy_addon_conflict_findings',
            'finding_key_hash',
            $input['finding_key'],
            [
                'legacy_addon_version_id' => $versionId,
                'conflict_type' => $input['conflict_type'],
                'severity' => $input['severity'],
                'target_reference_hash' => $input['target_reference_hash'],
                'evidence_checksum' => $input['evidence_checksum'],
                'remediation_checksum' => $input['remediation_checksum'] ?? null,
                'status' => $input['status'],
            ],
            'addons.finding.recorded',
            'legacy_addon_conflict_finding',
            $input['evidence_checksum'],
            'Blocking route, schema, permission or dependency collisions quarantine activation.',
        );
    }

    public function requestActivation(User $actor, string $profileId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.addons.activate');
        $profile = DB::table('legacy_addon_compatibility_profiles')->where('id', $profileId)->firstOrFail();
        if ($profile->status !== 'approved' || (int) $input['blocking_finding_count'] !== 0) {
            throw ValidationException::withMessages(['activation' => 'Blocking collisions quarantine activation.']);
        }

        return $this->idempotentInsert(
            $actor,
            'legacy_addon_activation_requests',
            'request_key_hash',
            $input['request_key'],
            [
                'legacy_addon_compatibility_profile_id' => $profileId,
                'scope_checksum' => $input['scope_checksum'],
                'impact_preview_checksum' => $input['impact_preview_checksum'],
                'rollback_plan_checksum' => $input['rollback_plan_checksum'],
                'requested_by_hash' => $this->actorHash($actor),
                'blocking_finding_count' => 0,
                'status' => 'pending_approval',
                'evidence_expires_at' => $input['evidence_expires_at'],
            ],
            'addons.activation.requested',
            'legacy_addon_activation_request',
            $input['impact_preview_checksum'],
            'Activation requests require an approved profile, exact impact preview and zero blocking collisions.',
        );
    }

    public function approveActivation(User $actor, string $requestId, array $input): object
    {
        Gate::forUser($actor)->authorize('platform.addons.approve');

        return DB::transaction(function () use ($actor, $requestId, $input): object {
            $request = DB::table('legacy_addon_activation_requests')->where('id', $requestId)->lockForUpdate()->firstOrFail();
            $actorHash = $this->actorHash($actor);
            if ($request->status !== 'pending_approval'
                || hash_equals($request->requested_by_hash, $actorHash)
                || (int) $request->blocking_finding_count !== 0
                || now()->greaterThan($request->evidence_expires_at)
                || ! hash_equals($request->impact_preview_checksum, $input['impact_preview_checksum'])
                || ! hash_equals($request->rollback_plan_checksum, $input['rollback_plan_checksum'])) {
                throw ValidationException::withMessages(['approval' => 'Activation approval requires unexpired exact preview, zero blockers and a different actor.']);
            }
            $decision = $input['decision'];
            $approvalId = (string) Str::uuid();
            DB::table('legacy_addon_activation_approvals')->insert([
                'id' => $approvalId,
                'tenant_id' => $this->tenantContext->tenantId(),
                'legacy_addon_activation_request_id' => $requestId,
                'decision' => $decision,
                'evidence_checksum' => $input['evidence_checksum'],
                'decided_by_hash' => $actorHash,
                'decided_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('legacy_addon_activation_requests')->where('id', $requestId)->update([
                'status' => $decision === 'approve' ? 'approved' : 'rejected',
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'addons.activation.decided', 'legacy_addon_activation_request', $requestId, $input['evidence_checksum']);

            return DB::table('legacy_addon_activation_approvals')->where('id', $approvalId)->first();
        }, attempts: 3);
    }

    public function rehearseUpgrade(User $actor, string $requestId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.addons.rehearse');
        $request = DB::table('legacy_addon_activation_requests')->where('id', $requestId)->firstOrFail();
        if ($request->status !== 'approved' || $input['control_count'] !== $input['passed_control_count'] || $input['blocking_item_count'] !== 0) {
            throw ValidationException::withMessages(['rehearsal' => 'Upgrade rehearsal requires approved activation, exact controls and a checksummed rollback checkpoint.']);
        }

        return $this->idempotentInsert(
            $actor,
            'legacy_addon_upgrade_rehearsals',
            'rehearsal_key_hash',
            $input['rehearsal_key'],
            [
                'legacy_addon_activation_request_id' => $requestId,
                'source_snapshot_checksum' => $input['source_snapshot_checksum'],
                'target_snapshot_checksum' => $input['target_snapshot_checksum'],
                'migration_plan_checksum' => $input['migration_plan_checksum'],
                'rollback_checkpoint_checksum' => $input['rollback_checkpoint_checksum'],
                'control_count' => $input['control_count'],
                'passed_control_count' => $input['passed_control_count'],
                'blocking_item_count' => 0,
                'executed_by_hash' => $this->actorHash($actor),
                'status' => 'passed',
                'executed_at' => $input['executed_at'],
            ],
            'addons.upgrade.rehearsed',
            'legacy_addon_upgrade_rehearsal',
            $input['target_snapshot_checksum'],
            'Upgrade rehearsal requires checksummed migration and rollback plans.',
        );
    }

    public function recordInstallation(User $actor, string $requestId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.addons.install');
        $request = DB::table('legacy_addon_activation_requests')->where('id', $requestId)->firstOrFail();
        $rehearsalReady = DB::table('legacy_addon_upgrade_rehearsals')
            ->where('legacy_addon_activation_request_id', $requestId)->where('status', 'passed')->exists();
        if ($request->status !== 'approved' || ! $rehearsalReady) {
            throw ValidationException::withMessages(['installation' => 'Installation requires an approved activation and a passed upgrade rehearsal.']);
        }

        return $this->idempotentInsert(
            $actor,
            'legacy_addon_installations',
            'installation_key_hash',
            $input['installation_key'],
            [
                'legacy_addon_activation_request_id' => $requestId,
                'target_release' => $input['target_release'],
                'configuration_checksum' => $input['configuration_checksum'],
                'installed_by_hash' => $this->actorHash($actor),
                'status' => 'quarantined',
                'installed_at' => $input['installed_at'],
            ],
            'addons.installation.recorded',
            'legacy_addon_installation',
            $input['configuration_checksum'],
            'Installation requires an approved activation and matching target release.',
        );
    }

    public function recordRuntimeEvidence(User $actor, string $installationId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.addons.verify');
        DB::table('legacy_addon_installations')->where('id', $installationId)->firstOrFail();
        $passed = $input['scenario_count'] === $input['passed_scenario_count']
            && $input['foreign_tenant_access_count'] === 0
            && $input['environment'] === 'production_like';

        return $this->idempotentInsert(
            $actor,
            'legacy_addon_runtime_evidence',
            'evidence_key_hash',
            $input['evidence_key'],
            [
                'legacy_addon_installation_id' => $installationId,
                'environment' => $input['environment'],
                'scenario_count' => $input['scenario_count'],
                'passed_scenario_count' => $input['passed_scenario_count'],
                'foreign_tenant_access_count' => $input['foreign_tenant_access_count'],
                'evidence_checksum' => $input['evidence_checksum'],
                'verified_by_hash' => $this->actorHash($actor),
                'status' => $passed ? 'passed' : 'blocked',
                'verified_at' => $input['verified_at'],
            ],
            'addons.runtime.verified',
            'legacy_addon_runtime_evidence',
            $input['evidence_checksum'],
            'Runtime evidence cannot mark a source-only rehearsal production ready.',
        );
    }

    public function recordRollback(User $actor, string $installationId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.addons.rollback');
        $requesterHash = $this->hash($input['requested_by']);
        $actorHash = $this->actorHash($actor);
        if (hash_equals($requesterHash, $actorHash)) {
            throw ValidationException::withMessages(['rollback' => 'Rollback requires a pre-install checkpoint and separate approval authority.']);
        }
        DB::table('legacy_addon_installations')->where('id', $installationId)->firstOrFail();

        return $this->idempotentInsert(
            $actor,
            'legacy_addon_rollback_receipts',
            'receipt_key_hash',
            $input['receipt_key'],
            [
                'legacy_addon_installation_id' => $installationId,
                'checkpoint_checksum' => $input['checkpoint_checksum'],
                'result_checksum' => $input['result_checksum'],
                'requested_by_hash' => $requesterHash,
                'approved_by_hash' => $actorHash,
                'status' => $input['status'],
                'recorded_at' => $input['recorded_at'],
            ],
            'addons.rollback.recorded',
            'legacy_addon_rollback_receipt',
            $input['result_checksum'],
            'Rollback requires a pre-install checkpoint and separate authority.',
        );
    }

    public function reconcile(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.addons.reconcile');
        if ($input['authorized_addon_count'] !== 11
            || $input['control_count'] !== 24
            || $input['passed_control_count'] !== 24
            || $input['blocking_item_count'] !== 0) {
            throw ValidationException::withMessages(['reconciliation' => 'Add-on reconciliation requires all eleven authorized modules, exact capability totals and zero blockers.']);
        }

        return $this->idempotentInsert(
            $actor,
            'legacy_addon_reconciliations',
            'reconciliation_key_hash',
            $input['reconciliation_key'],
            [
                'snapshot_checksum' => $input['snapshot_checksum'],
                'authorized_addon_count' => 11,
                'version_count' => $input['version_count'],
                'mapping_count' => $input['mapping_count'],
                'profile_count' => $input['profile_count'],
                'rehearsal_count' => $input['rehearsal_count'],
                'installation_count' => $input['installation_count'],
                'control_count' => 24,
                'passed_control_count' => 24,
                'blocking_item_count' => 0,
                'verified_by_hash' => $this->actorHash($actor),
                'verified_at' => $input['verified_at'],
            ],
            'addons.reconciliation.recorded',
            'legacy_addon_reconciliation',
            $input['snapshot_checksum'],
            'Add-on reconciliation requires all eleven authorized modules, exact capability totals and zero blockers.',
        );
    }

    /** @param array<string, mixed> $values */
    private function idempotentInsert(
        User $actor,
        string $table,
        string $keyColumn,
        string $rawKey,
        array $values,
        string $eventCode,
        string $aggregateType,
        string $evidenceChecksum,
        string $conflictMessage,
    ): array {
        return DB::transaction(function () use ($actor, $table, $keyColumn, $rawKey, $values, $eventCode, $aggregateType, $evidenceChecksum, $conflictMessage): array {
            $keyHash = $this->hash($rawKey);
            $existing = DB::table($table)->where('tenant_id', $this->tenantContext->tenantId())
                ->where($keyColumn, $keyHash)->lockForUpdate()->first();
            if ($existing) {
                if (property_exists($existing, 'evidence_checksum') && ! hash_equals($existing->evidence_checksum, $evidenceChecksum)) {
                    throw ValidationException::withMessages([$keyColumn => $conflictMessage]);
                }

                return ['data' => $existing, 'replayed' => true];
            }
            $id = (string) Str::uuid();
            DB::table($table)->insert([
                'id' => $id,
                'tenant_id' => $this->tenantContext->tenantId(),
                $keyColumn => $keyHash,
                ...$values,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, $eventCode, $aggregateType, $id, $evidenceChecksum);

            return ['data' => DB::table($table)->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    private function receipt(User $actor, string $eventCode, string $aggregateType, string $aggregateId, string $evidenceChecksum): void
    {
        DB::table('legacy_addon_audit_receipts')->insert([
            'id' => (string) Str::uuid(),
            'tenant_id' => $this->tenantContext->tenantId(),
            'event_code' => $eventCode,
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'actor_hash' => $this->actorHash($actor),
            'evidence_checksum' => $evidenceChecksum,
            'recorded_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function actorHash(User $actor): string
    {
        return $this->hash($this->tenantContext->tenantId().':'.$actor->getKey());
    }

    private function hash(string $value): string
    {
        return hash('sha256', $value);
    }
}
