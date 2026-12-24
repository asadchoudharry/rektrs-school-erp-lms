<?php

namespace App\Domain\Configuration;

use App\Contracts\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class GovernedConfigurationOperations
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function catalog(User $actor, array $filters): object
    {
        Gate::forUser($actor)->authorize('platform.configuration.read');

        $query = DB::table('tenant_configuration_sets')
            ->where('tenant_id', $this->tenantContext->tenantId())
            ->orderBy('domain_code')
            ->orderBy('scope_type');

        foreach (['domain_code', 'scope_type', 'status'] as $filter) {
            if (! empty($filters[$filter])) {
                $query->where($filter, $filters[$filter]);
            }
        }

        return $query->paginate((int) ($filters['per_page'] ?? 25));
    }

    public function createSet(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.configuration.manage');

        return DB::transaction(function () use ($actor, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['set_key']);
            $this->advisoryLock("configuration-set:{$tenantId}:{$keyHash}");

            $existing = DB::table('tenant_configuration_sets')
                ->where('tenant_id', $tenantId)
                ->where('set_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                $existingScopeId = $existing->scope_id === null ? null : (string) $existing->scope_id;
                $requestedScopeId = $input['scope_id'] ?? null;
                $schemaEvidenceMatches = $this->receiptEvidenceMatches(
                    'configuration.set.created',
                    'configuration_set',
                    (string) $existing->id,
                    null,
                    $input['schema_checksum'],
                );

                if ($existing->domain_code !== $input['domain_code']
                    || $existing->scope_type !== $input['scope_type']
                    || $existingScopeId !== $requestedScopeId
                    || $existing->schema_version !== $input['schema_version']
                    || ! $schemaEvidenceMatches) {
                    throw ValidationException::withMessages([
                        'set_key' => 'Configuration-set replay has conflicting domain, scope or schema evidence.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $id = (string) Str::uuid7();
            DB::table('tenant_configuration_sets')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'set_key_hash' => $keyHash,
                'domain_code' => $input['domain_code'],
                'scope_type' => $input['scope_type'],
                'scope_id' => $input['scope_id'] ?? null,
                'schema_version' => $input['schema_version'],
                'status' => 'draft',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'configuration.set.created', 'configuration_set', $id, $input['schema_checksum']);

            return ['data' => DB::table('tenant_configuration_sets')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function stageVersion(User $actor, string $setId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.configuration.manage');
        $this->assertNoSecretKeys($input['configuration']);

        return DB::transaction(function () use ($actor, $setId, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $set = DB::table('tenant_configuration_sets')->where('id', $setId)->lockForUpdate()->firstOrFail();
            if (! $this->receiptEvidenceMatches(
                'configuration.set.created',
                'configuration_set',
                (string) $set->id,
                null,
                $input['schema_checksum'],
            )) {
                throw ValidationException::withMessages([
                    'schema_checksum' => 'Configuration version must use the schema checksum bound to its configuration set.',
                ]);
            }

            $this->advisoryLock("configuration-version:{$tenantId}:{$input['configuration_checksum']}");
            $existing = DB::table('tenant_configuration_versions')
                ->where('tenant_id', $tenantId)
                ->where('configuration_checksum', $input['configuration_checksum'])
                ->lockForUpdate()
                ->first();
            if ($existing) {
                $storedConfiguration = json_decode((string) $existing->configuration_json, true, 512, JSON_THROW_ON_ERROR);
                if ((string) $existing->configuration_set_id !== (string) $set->id
                    || (int) $existing->version !== (int) $input['version']
                    || ! hash_equals((string) $existing->schema_checksum, $input['schema_checksum'])
                    || $storedConfiguration != $input['configuration']
                    || ! $this->sameInstant($existing->effective_from, $input['effective_from'] ?? null)
                    || ! $this->sameInstant($existing->effective_until, $input['effective_until'] ?? null)) {
                    throw ValidationException::withMessages([
                        'configuration_checksum' => 'Configuration-version replay has conflicting set, version, schema, payload or effective-period evidence.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $latest = (int) DB::table('tenant_configuration_versions')
                ->where('configuration_set_id', $set->id)
                ->max('version');
            if ($input['version'] !== $latest + 1) {
                throw ValidationException::withMessages([
                    'version' => 'Configuration versions must advance monotonically without gaps.',
                ]);
            }

            $id = (string) Str::uuid7();
            DB::table('tenant_configuration_versions')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'configuration_set_id' => $set->id,
                'version' => $input['version'],
                'configuration_json' => json_encode($input['configuration'], JSON_THROW_ON_ERROR),
                'configuration_checksum' => $input['configuration_checksum'],
                'schema_checksum' => $input['schema_checksum'],
                'requested_by_hash' => $this->actorHash($actor),
                'status' => 'staged',
                'effective_from' => $input['effective_from'] ?? null,
                'effective_until' => $input['effective_until'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'configuration.version.staged', 'configuration_version', $id, $input['configuration_checksum']);

            return ['data' => DB::table('tenant_configuration_versions')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function previewImpact(User $actor, string $versionId, array $input): object
    {
        Gate::forUser($actor)->authorize('platform.configuration.manage');

        return DB::transaction(function () use ($actor, $versionId, $input): object {
            $version = DB::table('tenant_configuration_versions')->where('id', $versionId)->lockForUpdate()->firstOrFail();

            if (in_array($version->status, ['impact_verified', 'approved', 'published'], true)) {
                if (hash_equals((string) $version->configuration_checksum, $input['configuration_checksum'])
                    && hash_equals((string) $version->impact_checksum, $input['impact_checksum'])) {
                    return $version;
                }

                throw ValidationException::withMessages([
                    'impact' => 'Configuration impact replay has conflicting checksum evidence.',
                ]);
            }

            if ($version->status !== 'staged'
                || ! hash_equals($version->configuration_checksum, $input['configuration_checksum'])
                || $input['affected_record_count'] < 0
                || $input['blocking_item_count'] > 0) {
                throw ValidationException::withMessages([
                    'impact' => 'Configuration impact preview requires exact staged evidence and zero blockers.',
                ]);
            }

            DB::table('tenant_configuration_versions')->where('id', $versionId)->update([
                'impact_checksum' => $input['impact_checksum'],
                'status' => 'impact_verified',
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'configuration.impact.verified', 'configuration_version', $versionId, $input['impact_checksum']);

            return DB::table('tenant_configuration_versions')->where('id', $versionId)->first();
        }, attempts: 3);
    }

    public function approveVersion(User $actor, string $versionId, array $input): object
    {
        Gate::forUser($actor)->authorize('platform.configuration.approve');

        return DB::transaction(function () use ($actor, $versionId, $input): object {
            $version = DB::table('tenant_configuration_versions')->where('id', $versionId)->lockForUpdate()->firstOrFail();
            $actorHash = $this->actorHash($actor);

            if (in_array($version->status, ['approved', 'published'], true)) {
                if ((string) $version->approved_by_hash === $actorHash
                    && hash_equals((string) $version->impact_checksum, $input['impact_checksum'])
                    && $this->receiptEvidenceMatches(
                        'configuration.version.approved',
                        'configuration_version',
                        $versionId,
                        $actorHash,
                        $input['approval_evidence_checksum'],
                    )) {
                    return $version;
                }

                throw ValidationException::withMessages([
                    'version' => 'Configuration approval replay has conflicting actor or evidence.',
                ]);
            }

            if ($version->status !== 'impact_verified'
                || hash_equals($version->requested_by_hash, $actorHash)
                || ! hash_equals((string) $version->impact_checksum, $input['impact_checksum'])) {
                throw ValidationException::withMessages([
                    'version' => 'Configuration approval requires impact-verified evidence and a different authorized actor.',
                ]);
            }

            DB::table('tenant_configuration_versions')->where('id', $versionId)->update([
                'approved_by_hash' => $actorHash,
                'status' => 'approved',
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'configuration.version.approved', 'configuration_version', $versionId, $input['approval_evidence_checksum']);

            return DB::table('tenant_configuration_versions')->where('id', $versionId)->first();
        }, attempts: 3);
    }

    public function publishVersion(User $actor, string $versionId, array $input): object
    {
        Gate::forUser($actor)->authorize('platform.configuration.publish');

        return DB::transaction(function () use ($actor, $versionId, $input): object {
            $version = DB::table('tenant_configuration_versions')->where('id', $versionId)->lockForUpdate()->firstOrFail();
            $actorHash = $this->actorHash($actor);

            if ($version->status === 'published') {
                if (hash_equals((string) $version->configuration_checksum, $input['configuration_checksum'])
                    && $this->receiptEvidenceMatches(
                        'configuration.version.published',
                        'configuration_version',
                        $versionId,
                        $actorHash,
                        $input['publication_evidence_checksum'],
                    )) {
                    return $version;
                }

                throw ValidationException::withMessages([
                    'version' => 'Configuration publication replay has conflicting actor or evidence.',
                ]);
            }

            if ($version->status !== 'approved'
                || ! hash_equals($version->configuration_checksum, $input['configuration_checksum'])
                || Carbon::parse($input['published_at'])->isFuture()) {
                throw ValidationException::withMessages([
                    'version' => 'Publishing requires the exact approved checksum and server-observed publication time.',
                ]);
            }

            DB::table('tenant_configuration_versions')
                ->where('configuration_set_id', $version->configuration_set_id)
                ->where('status', 'published')
                ->update(['status' => 'superseded', 'updated_at' => now()]);
            DB::table('tenant_configuration_versions')->where('id', $versionId)->update([
                'status' => 'published',
                'published_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tenant_configuration_sets')->where('id', $version->configuration_set_id)->update([
                'status' => 'active',
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'configuration.version.published', 'configuration_version', $versionId, $input['publication_evidence_checksum']);

            return DB::table('tenant_configuration_versions')->where('id', $versionId)->first();
        }, attempts: 3);
    }

    public function upsertReferenceValue(User $actor, string $catalogId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.configuration.reference.manage');
        $this->assertNoSecretKeys($input['localized_labels']);

        return DB::transaction(function () use ($actor, $catalogId, $input): array {
            DB::table('tenant_reference_catalogs')->where('id', $catalogId)->where('status', 'active')->firstOrFail();
            $existing = DB::table('tenant_reference_values')
                ->where('catalog_id', $catalogId)
                ->where('value_code', $input['value_code'])
                ->lockForUpdate()
                ->first();
            if ($existing && ! hash_equals($existing->value_checksum, $input['value_checksum'])) {
                throw ValidationException::withMessages([
                    'value_code' => 'Published reference codes are immutable; stage a new effective version instead.',
                ]);
            }
            if ($existing) {
                return ['data' => $existing, 'replayed' => true];
            }

            $id = (string) Str::uuid7();
            DB::table('tenant_reference_values')->insert([
                'id' => $id,
                'tenant_id' => $this->tenantContext->tenantId(),
                'catalog_id' => $catalogId,
                'value_code' => $input['value_code'],
                'localized_labels' => json_encode($input['localized_labels'], JSON_THROW_ON_ERROR),
                'sort_order' => $input['sort_order'],
                'selectable' => $input['selectable'],
                'value_checksum' => $input['value_checksum'],
                'effective_from' => $input['effective_from'],
                'effective_until' => $input['effective_until'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'reference.value.created', 'reference_value', $id, $input['value_checksum']);

            return ['data' => DB::table('tenant_reference_values')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function allocateNumber(User $actor, string $sequenceId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.configuration.number.allocate');

        return DB::transaction(function () use ($actor, $sequenceId, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['allocation_key']);
            $this->advisoryLock("number-allocation:{$tenantId}:{$keyHash}");

            $existing = DB::table('tenant_number_allocations')
                ->where('tenant_id', $tenantId)
                ->where('allocation_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ((string) $existing->sequence_id !== $sequenceId
                    || (string) $existing->aggregate_id !== $input['aggregate_id']
                    || (string) $existing->period_key !== $input['period_key']
                    || ! hash_equals((string) $existing->allocation_checksum, $input['allocation_checksum'])) {
                    throw ValidationException::withMessages([
                        'allocation_key' => 'Number-allocation replay belongs to a different aggregate or has conflicting sequence, period or checksum evidence.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $sequence = DB::table('tenant_number_sequences')->where('id', $sequenceId)->where('status', 'active')->lockForUpdate()->firstOrFail();
            if ((int) $sequence->version !== $input['expected_version']) {
                throw ValidationException::withMessages([
                    'expected_version' => 'Number sequence changed; refresh before allocating.',
                ]);
            }

            $allocated = (int) $sequence->next_value;
            $rendered = str_replace(
                ['{period}', '{number}'],
                [$input['period_key'], str_pad((string) $allocated, (int) $sequence->padding_width, '0', STR_PAD_LEFT)],
                $sequence->format_pattern,
            );
            $id = (string) Str::uuid7();
            DB::table('tenant_number_allocations')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'sequence_id' => $sequence->id,
                'allocation_key_hash' => $keyHash,
                'aggregate_id' => $input['aggregate_id'],
                'period_key' => $input['period_key'],
                'allocated_value' => $allocated,
                'rendered_number' => $rendered,
                'allocation_checksum' => $input['allocation_checksum'],
                'allocated_at' => $input['allocated_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tenant_number_sequences')->where('id', $sequence->id)->update([
                'next_value' => $allocated + 1,
                'version' => ((int) $sequence->version) + 1,
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'number.sequence.allocated', 'number_allocation', $id, $input['allocation_checksum']);

            return ['data' => DB::table('tenant_number_allocations')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 5);
    }

    public function recordDrift(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.configuration.drift.record');

        return DB::transaction(function () use ($actor, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['probe_key']);
            $this->advisoryLock("configuration-drift:{$tenantId}:{$keyHash}");

            $existing = DB::table('tenant_configuration_drift_receipts')
                ->where('tenant_id', $tenantId)
                ->where('probe_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ((string) $existing->configuration_version_id !== $input['configuration_version_id']
                    || (string) $existing->environment !== $input['environment']
                    || ! hash_equals((string) $existing->expected_checksum, $input['expected_checksum'])
                    || ! hash_equals((string) $existing->observed_checksum, $input['observed_checksum'])
                    || ! hash_equals((string) $existing->evidence_checksum, $input['evidence_checksum'])
                    || ! $this->sameInstant($existing->observed_at, $input['observed_at'])
                    || ! $this->sameInstant($existing->expires_at, $input['expires_at'])) {
                    throw ValidationException::withMessages([
                        'probe_key' => 'Drift-probe replay has conflicting evidence.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            DB::table('tenant_configuration_versions')
                ->where('id', $input['configuration_version_id'])
                ->where('status', 'published')
                ->lockForUpdate()
                ->firstOrFail();

            if (Carbon::parse($input['expires_at'])->greaterThan(Carbon::parse($input['observed_at'])->addMinutes(30))) {
                throw ValidationException::withMessages([
                    'expires_at' => 'Configuration drift evidence must expire within 30 minutes.',
                ]);
            }

            $status = hash_equals($input['expected_checksum'], $input['observed_checksum']) ? 'in_sync' : 'drifted';
            $id = (string) Str::uuid7();
            DB::table('tenant_configuration_drift_receipts')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'probe_key_hash' => $keyHash,
                'configuration_version_id' => $input['configuration_version_id'],
                'environment' => $input['environment'],
                'expected_checksum' => $input['expected_checksum'],
                'observed_checksum' => $input['observed_checksum'],
                'status' => $status,
                'evidence_checksum' => $input['evidence_checksum'],
                'observed_at' => $input['observed_at'],
                'expires_at' => $input['expires_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'configuration.drift.observed', 'configuration_drift', $id, $input['evidence_checksum']);

            return ['data' => DB::table('tenant_configuration_drift_receipts')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function reconcile(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.configuration.reconcile');
        if ($input['control_count'] !== 18
            || $input['passed_control_count'] !== 18
            || $input['blocking_item_count'] !== 0
            || $input['allocation_count'] < $input['sequence_count']) {
            throw ValidationException::withMessages([
                'reconciliation' => 'Configuration reconciliation requires 18 passing controls, zero blockers and exact sequence totals.',
            ]);
        }

        return DB::transaction(function () use ($actor, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['run_key']);
            $this->advisoryLock("configuration-reconciliation:{$tenantId}:{$keyHash}");

            $existing = DB::table('tenant_configuration_reconciliations')
                ->where('tenant_id', $tenantId)
                ->where('run_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                foreach ([
                    'configuration_set_count',
                    'published_version_count',
                    'reference_value_count',
                    'sequence_count',
                    'allocation_count',
                    'drift_receipt_count',
                    'control_count',
                    'passed_control_count',
                    'blocking_item_count',
                ] as $field) {
                    if ((int) $existing->{$field} !== (int) $input[$field]) {
                        throw ValidationException::withMessages([
                            'run_key' => 'Reconciliation replay has conflicting report evidence.',
                        ]);
                    }
                }
                foreach ([
                    'configuration_control_checksum',
                    'reference_control_checksum',
                    'sequence_control_checksum',
                    'report_checksum',
                ] as $field) {
                    if (! hash_equals((string) $existing->{$field}, $input[$field])) {
                        throw ValidationException::withMessages([
                            'run_key' => 'Reconciliation replay has conflicting report evidence.',
                        ]);
                    }
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $id = (string) Str::uuid7();
            DB::table('tenant_configuration_reconciliations')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'run_key_hash' => $keyHash,
                ...collect($input)->except(['run_key'])->all(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'configuration.reconciled', 'configuration_reconciliation', $id, $input['report_checksum']);

            return ['data' => DB::table('tenant_configuration_reconciliations')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    private function assertNoSecretKeys(array $value): void
    {
        $walk = function (array $node) use (&$walk): bool {
            foreach ($node as $key => $item) {
                if (preg_match('/(?:password|secret|api[_-]?key|token|credential)/i', (string) $key)) {
                    return false;
                }
                if (is_array($item) && ! $walk($item)) {
                    return false;
                }
            }

            return true;
        };
        if (! $walk($value)) {
            throw ValidationException::withMessages([
                'configuration' => 'Configuration payloads may contain secret references, never secret material.',
            ]);
        }
    }

    private function advisoryLock(string $key): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$key]);
        }
    }

    private function receiptEvidenceMatches(
        string $event,
        string $aggregateType,
        string $aggregateId,
        ?string $actorHash,
        string $checksum,
    ): bool {
        $query = DB::table('tenant_configuration_audit_receipts')
            ->where('tenant_id', $this->tenantContext->tenantId())
            ->where('event_code', $event)
            ->where('aggregate_type', $aggregateType)
            ->where('aggregate_id', $aggregateId)
            ->where('evidence_checksum', $checksum);

        if ($actorHash !== null) {
            $query->where('actor_hash', $actorHash);
        }

        return $query->exists();
    }

    private function sameInstant(mixed $stored, mixed $requested): bool
    {
        if ($stored === null || $requested === null) {
            return $stored === null && $requested === null;
        }

        return Carbon::parse((string) $stored)->equalTo(Carbon::parse((string) $requested));
    }

    private function receipt(User $actor, string $event, string $aggregateType, string $aggregateId, string $checksum): void
    {
        DB::table('tenant_configuration_audit_receipts')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $this->tenantContext->tenantId(),
            'event_code' => $event,
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'actor_hash' => $this->actorHash($actor),
            'evidence_checksum' => $checksum,
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function actorHash(User $actor): string
    {
        return hash('sha256', $this->tenantContext->tenantId().'|'.$actor->getAuthIdentifier());
    }

    private function hash(string $value): string
    {
        return hash('sha256', $this->tenantContext->tenantId().'|'.$value);
    }
}
