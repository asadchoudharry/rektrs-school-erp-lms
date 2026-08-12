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
            $existing = DB::table('tenant_configuration_sets')
                ->where('tenant_id', $tenantId)
                ->where('set_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->domain_code !== $input['domain_code']
                    || $existing->schema_version !== $input['schema_version']) {
                    throw ValidationException::withMessages([
                        'set_key' => 'Configuration-set replay has conflicting domain or schema evidence.',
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
            $set = DB::table('tenant_configuration_sets')->where('id', $setId)->lockForUpdate()->firstOrFail();
            $latest = (int) DB::table('tenant_configuration_versions')
                ->where('configuration_set_id', $set->id)
                ->max('version');
            if ($input['version'] !== $latest + 1) {
                throw ValidationException::withMessages([
                    'version' => 'Configuration versions must advance monotonically without gaps.',
                ]);
            }
            $existing = DB::table('tenant_configuration_versions')
                ->where('tenant_id', $this->tenantContext->tenantId())
                ->where('configuration_checksum', $input['configuration_checksum'])
                ->first();
            if ($existing) {
                return ['data' => $existing, 'replayed' => true];
            }

            $id = (string) Str::uuid7();
            DB::table('tenant_configuration_versions')->insert([
                'id' => $id,
                'tenant_id' => $this->tenantContext->tenantId(),
                'configuration_set_id' => $set->id,
                'version' => $input['version'],
                'configuration_json' => json_encode($input['configuration']),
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
        $version = DB::table('tenant_configuration_versions')->where('id', $versionId)->firstOrFail();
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
    }

    public function approveVersion(User $actor, string $versionId, array $input): object
    {
        Gate::forUser($actor)->authorize('platform.configuration.approve');

        return DB::transaction(function () use ($actor, $versionId, $input): object {
            $version = DB::table('tenant_configuration_versions')->where('id', $versionId)->lockForUpdate()->firstOrFail();
            $actorHash = $this->actorHash($actor);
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
                'published_at' => $input['published_at'],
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
                'localized_labels' => json_encode($input['localized_labels']),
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
            $keyHash = $this->hash($input['allocation_key']);
            $existing = DB::table('tenant_number_allocations')
                ->where('tenant_id', $this->tenantContext->tenantId())
                ->where('allocation_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ((string) $existing->aggregate_id !== $input['aggregate_id']) {
                    throw ValidationException::withMessages([
                        'allocation_key' => 'Number-allocation replay belongs to a different aggregate.',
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
                'tenant_id' => $this->tenantContext->tenantId(),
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
            $keyHash = $this->hash($input['probe_key']);
            $existing = DB::table('tenant_configuration_drift_receipts')
                ->where('tenant_id', $this->tenantContext->tenantId())
                ->where('probe_key_hash', $keyHash)
                ->first();
            if ($existing) {
                if (! hash_equals($existing->evidence_checksum, $input['evidence_checksum'])) {
                    throw ValidationException::withMessages([
                        'probe_key' => 'Drift-probe replay has conflicting evidence.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }
            if (Carbon::parse($input['expires_at'])->greaterThan(Carbon::parse($input['observed_at'])->addMinutes(30))) {
                throw ValidationException::withMessages([
                    'expires_at' => 'Configuration drift evidence must expire within 30 minutes.',
                ]);
            }

            $status = hash_equals($input['expected_checksum'], $input['observed_checksum']) ? 'in_sync' : 'drifted';
            $id = (string) Str::uuid7();
            DB::table('tenant_configuration_drift_receipts')->insert([
                'id' => $id,
                'tenant_id' => $this->tenantContext->tenantId(),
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
            $keyHash = $this->hash($input['run_key']);
            $existing = DB::table('tenant_configuration_reconciliations')
                ->where('tenant_id', $this->tenantContext->tenantId())
                ->where('run_key_hash', $keyHash)
                ->first();
            if ($existing) {
                if (! hash_equals($existing->report_checksum, $input['report_checksum'])) {
                    throw ValidationException::withMessages([
                        'run_key' => 'Reconciliation replay has conflicting report evidence.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $id = (string) Str::uuid7();
            DB::table('tenant_configuration_reconciliations')->insert([
                'id' => $id,
                'tenant_id' => $this->tenantContext->tenantId(),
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
