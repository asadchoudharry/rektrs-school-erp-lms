<?php

namespace App\Domain\Imports;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Onboarding\Support\FreshSchoolDatabase;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class GovernedImportOperations
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function stageTemplate(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.imports.manage');

        return DB::transaction(function () use ($actor, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['template_key']);
            $existing = DB::table('tenant_import_templates')
                ->where('tenant_id', $tenantId)
                ->where('template_key_hash', $keyHash)
                ->where('version', $input['version'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ($existing->schema_signature !== $input['schema_signature']) {
                    throw ValidationException::withMessages([
                        'template_key' => 'Template version was replayed with a different schema signature.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $id = (string) Str::uuid7();
            DB::table('tenant_import_templates')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'template_key_hash' => $keyHash,
                'version' => $input['version'],
                'domain' => $input['domain'],
                'required_columns' => json_encode(array_values($input['required_columns']), JSON_THROW_ON_ERROR),
                'foreign_key_rules' => json_encode($input['foreign_key_rules'], JSON_THROW_ON_ERROR),
                'schema_signature' => $input['schema_signature'],
                'requested_by_hash' => $this->actorHash($actor),
                'requested_actor_hash' => $this->stableActorHash($actor),
                'status' => 'staged',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'import.template.staged', 'tenant_import_template', $id, $input['schema_signature']);

            return [
                'data' => DB::table('tenant_import_templates')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }

    public function approveTemplate(User $actor, string $templateId, string $evidenceChecksum): object
    {
        Gate::forUser($actor)->authorize('platform.imports.approve');

        return DB::transaction(function () use ($actor, $templateId, $evidenceChecksum): object {
            $template = DB::table('tenant_import_templates')->where('id', $templateId)->lockForUpdate()->firstOrFail();
            $actorHash = $this->actorHash($actor);
            if ($template->status !== 'staged' || $template->requested_actor_hash === null
                || hash_equals($template->requested_actor_hash, $this->stableActorHash($actor))) {
                throw ValidationException::withMessages([
                    'template' => 'A staged template requires approval by a different authorized actor.',
                ]);
            }
            DB::table('tenant_import_templates')->where('id', $templateId)->update([
                'status' => 'approved',
                'approved_by_hash' => $actorHash,
                'approved_actor_hash' => $this->stableActorHash($actor),
                'approval_evidence_checksum' => $evidenceChecksum,
                'approved_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'import.template.approved', 'tenant_import_template', $templateId, $evidenceChecksum);

            return DB::table('tenant_import_templates')->where('id', $templateId)->first();
        }, attempts: 3);
    }

    public function createBatch(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.imports.manage');

        return DB::transaction(function () use ($actor, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            if ($input['source_system'] === 'smart_school_7_2') {
                FreshSchoolDatabase::rejectLegacyImport($tenantId);
            }
            $template = DB::table('tenant_import_templates')
                ->where('id', $input['template_id'])
                ->where('status', 'approved')
                ->firstOrFail();
            $batchKeyHash = $this->hash($input['batch_key']);
            $existing = DB::table('tenant_import_batches')
                ->where('tenant_id', $tenantId)
                ->where(function ($query) use ($batchKeyHash, $input): void {
                    $query->where('batch_key_hash', $batchKeyHash)
                        ->orWhere('source_fingerprint', $input['source_fingerprint']);
                })
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ($existing->source_checksum !== $input['source_checksum']
                    || $existing->mapping_checksum !== $input['mapping_checksum']) {
                    throw ValidationException::withMessages([
                        'source_fingerprint' => 'Duplicate source fingerprint has conflicting content or mapping.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $id = (string) Str::uuid7();
            DB::table('tenant_import_batches')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'template_id' => $template->id,
                'batch_key_hash' => $batchKeyHash,
                'source_system' => $input['source_system'],
                'source_fingerprint' => $input['source_fingerprint'],
                'source_checksum' => $input['source_checksum'],
                'mapping_checksum' => $input['mapping_checksum'],
                'source_row_count' => $input['source_row_count'],
                'chunk_size' => $input['chunk_size'],
                'status' => 'staged',
                'requested_by_hash' => $this->actorHash($actor),
                'requested_actor_hash' => $this->stableActorHash($actor),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'import.batch.staged', 'tenant_import_batch', $id, $input['source_checksum']);

            return [
                'data' => DB::table('tenant_import_batches')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }

    public function recordValidation(User $actor, string $batchId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.imports.validate');

        return DB::transaction(function () use ($actor, $batchId, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $batch = DB::table('tenant_import_batches')->where('id', $batchId)->lockForUpdate()->firstOrFail();
            $template = DB::table('tenant_import_templates')->where('id', $batch->template_id)->firstOrFail();
            if (! in_array($batch->status, ['staged', 'validated'], true)
                || $template->schema_signature !== $input['schema_signature']
                || (int) $batch->source_row_count !== $input['valid_row_count'] + $input['invalid_row_count']) {
                throw ValidationException::withMessages([
                    'validation' => 'Schema signature, batch state, or source control total is invalid.',
                ]);
            }
            $keyHash = $this->hash($input['validation_key']);
            $existing = DB::table('tenant_import_validation_runs')
                ->where('tenant_id', $tenantId)
                ->where('validation_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->report_checksum !== $input['report_checksum']) {
                    throw ValidationException::withMessages([
                        'validation_key' => 'Validation replay has a different report checksum.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }
            $id = (string) Str::uuid7();
            $status = $input['blocking_item_count'] === 0 ? 'passed' : 'blocked';
            DB::table('tenant_import_validation_runs')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'batch_id' => $batchId,
                'validation_key_hash' => $keyHash,
                'valid_row_count' => $input['valid_row_count'],
                'invalid_row_count' => $input['invalid_row_count'],
                'duplicate_row_count' => $input['duplicate_row_count'],
                'orphan_row_count' => $input['orphan_row_count'],
                'blocking_item_count' => $input['blocking_item_count'],
                'schema_signature' => $input['schema_signature'],
                'report_checksum' => $input['report_checksum'],
                'error_artifact_checksum' => $input['error_artifact_checksum'],
                'status' => $status,
                'recorded_by_hash' => $this->actorHash($actor),
                'validated_at' => $input['validated_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tenant_import_batches')->where('id', $batchId)->update([
                'status' => $status === 'passed' ? 'validated' : 'blocked',
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'import.validation.recorded', 'tenant_import_batch', $batchId, $input['report_checksum']);

            return [
                'data' => DB::table('tenant_import_validation_runs')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }

    public function approveBatch(User $actor, string $batchId, array $input): object
    {
        Gate::forUser($actor)->authorize('platform.imports.approve');

        return DB::transaction(function () use ($actor, $batchId, $input): object {
            $batch = DB::table('tenant_import_batches')->where('id', $batchId)->lockForUpdate()->firstOrFail();
            $validation = DB::table('tenant_import_validation_runs')
                ->where('batch_id', $batchId)
                ->latest('validated_at')
                ->firstOrFail();
            $actorHash = $this->actorHash($actor);
            if ($batch->status !== 'validated'
                || $validation->status !== 'passed'
                || (int) $validation->blocking_item_count !== 0
                || $validation->report_checksum !== $input['validation_report_checksum']
                || $batch->requested_actor_hash === null
                || hash_equals($batch->requested_actor_hash, $this->stableActorHash($actor))) {
                throw ValidationException::withMessages([
                    'approval' => 'Batch requires zero blockers, matching validation evidence, and a different approver.',
                ]);
            }
            DB::table('tenant_import_batch_approvals')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $this->tenantContext->tenantId(),
                'batch_id' => $batchId,
                'validation_report_checksum' => $input['validation_report_checksum'],
                'requested_by_hash' => $batch->requested_by_hash,
                'approved_by_hash' => $actorHash,
                'requested_actor_hash' => $batch->requested_actor_hash,
                'approved_actor_hash' => $this->stableActorHash($actor),
                'approval_evidence_checksum' => $input['approval_evidence_checksum'],
                'approved_at' => now(),
                'created_at' => now(),
            ]);
            DB::table('tenant_import_batches')->where('id', $batchId)->update([
                'status' => 'approved',
                'approved_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'import.batch.approved', 'tenant_import_batch', $batchId, $input['approval_evidence_checksum']);

            return DB::table('tenant_import_batches')->where('id', $batchId)->first();
        }, attempts: 3);
    }

    public function recordChunk(User $actor, string $batchId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.imports.execute');

        return DB::transaction(function () use ($actor, $batchId, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $batch = DB::table('tenant_import_batches')->where('id', $batchId)->lockForUpdate()->firstOrFail();
            if (! in_array($batch->status, ['approved', 'running'], true)
                || $input['source_row_count'] !== $input['target_row_count'] + $input['rejected_row_count']) {
                throw ValidationException::withMessages([
                    'chunk' => 'Only approved/running batches with exact row controls can accept a chunk.',
                ]);
            }
            $keyHash = $this->hash($input['chunk_key']);
            $existing = DB::table('tenant_import_chunks')
                ->where('tenant_id', $tenantId)
                ->where('chunk_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->checkpoint_checksum !== $input['checkpoint_checksum']) {
                    throw ValidationException::withMessages([
                        'chunk_key' => 'Chunk replay has conflicting checkpoint evidence.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }
            $expectedOrdinal = ((int) DB::table('tenant_import_chunks')->where('batch_id', $batchId)->max('ordinal')) + 1;
            if ($input['ordinal'] !== $expectedOrdinal) {
                throw ValidationException::withMessages([
                    'ordinal' => "Expected the next monotonic chunk ordinal {$expectedOrdinal}.",
                ]);
            }
            $id = (string) Str::uuid7();
            DB::table('tenant_import_chunks')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'batch_id' => $batchId,
                'chunk_key_hash' => $keyHash,
                'ordinal' => $input['ordinal'],
                'source_row_count' => $input['source_row_count'],
                'target_row_count' => $input['target_row_count'],
                'rejected_row_count' => $input['rejected_row_count'],
                'source_checksum' => $input['source_checksum'],
                'target_checksum' => $input['target_checksum'],
                'checkpoint_checksum' => $input['checkpoint_checksum'],
                'status' => 'committed',
                'executed_at' => $input['executed_at'],
                'created_at' => now(),
            ]);
            DB::table('tenant_import_batches')->where('id', $batchId)->update([
                'status' => 'running',
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'import.chunk.committed', 'tenant_import_batch', $batchId, $input['checkpoint_checksum']);

            return [
                'data' => DB::table('tenant_import_chunks')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }

    public function recordRollback(User $actor, string $batchId, array $input): object
    {
        Gate::forUser($actor)->authorize('platform.imports.rollback');

        return DB::transaction(function () use ($actor, $batchId, $input): object {
            $batch = DB::table('tenant_import_batches')->where('id', $batchId)->lockForUpdate()->firstOrFail();
            if (! in_array($batch->status, ['approved', 'running', 'completed'], true)
                || $input['expected_record_count'] !== $input['reverted_record_count']
                || hash_equals($input['executed_by_hash'], $input['verified_by_hash'])) {
                throw ValidationException::withMessages([
                    'rollback' => 'Rollback requires exact counts, dual control, and an executable batch state.',
                ]);
            }
            $id = (string) Str::uuid7();
            DB::table('tenant_import_rollback_receipts')->insert([
                'id' => $id,
                'tenant_id' => $this->tenantContext->tenantId(),
                'batch_id' => $batchId,
                'rollback_key_hash' => $this->hash($input['rollback_key']),
                'expected_record_count' => $input['expected_record_count'],
                'reverted_record_count' => $input['reverted_record_count'],
                'pre_rollback_checksum' => $input['pre_rollback_checksum'],
                'post_rollback_checksum' => $input['post_rollback_checksum'],
                'executed_by_hash' => $input['executed_by_hash'],
                'verified_by_hash' => $input['verified_by_hash'],
                'evidence_checksum' => $input['evidence_checksum'],
                'status' => 'verified',
                'rolled_back_at' => $input['rolled_back_at'],
                'verified_at' => $input['verified_at'],
                'created_at' => now(),
            ]);
            DB::table('tenant_import_batches')->where('id', $batchId)->update([
                'status' => 'rolled_back',
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'import.rollback.verified', 'tenant_import_batch', $batchId, $input['evidence_checksum']);

            return DB::table('tenant_import_rollback_receipts')->where('id', $id)->first();
        }, attempts: 3);
    }

    public function reconcile(User $actor, string $batchId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.imports.reconcile');

        return DB::transaction(function () use ($actor, $batchId, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $batch = DB::table('tenant_import_batches')->where('id', $batchId)->lockForUpdate()->firstOrFail();
            $keyHash = $this->hash($input['run_key']);
            $existing = DB::table('tenant_import_reconciliation_runs')
                ->where('tenant_id', $tenantId)
                ->where('run_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->report_checksum !== $input['report_checksum']) {
                    throw ValidationException::withMessages([
                        'run_key' => 'Reconciliation replay has conflicting evidence.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $chunkTotals = DB::table('tenant_import_chunks')
                ->where('batch_id', $batchId)
                ->selectRaw('COALESCE(SUM(source_row_count),0) AS source_rows')
                ->selectRaw('COALESCE(SUM(target_row_count),0) AS target_rows')
                ->selectRaw('COALESCE(SUM(rejected_row_count),0) AS rejected_rows')
                ->first();
            $passed = (int) $batch->source_row_count === $input['source_row_count']
                && (int) $chunkTotals->source_rows === $input['source_row_count']
                && (int) $chunkTotals->target_rows === $input['target_row_count']
                && (int) $chunkTotals->rejected_rows === $input['rejected_row_count']
                && $input['source_row_count'] === $input['target_row_count'] + $input['rejected_row_count']
                && $input['control_count'] === $input['passed_control_count']
                && $input['blocking_item_count'] === 0;
            $id = (string) Str::uuid7();
            DB::table('tenant_import_reconciliation_runs')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'batch_id' => $batchId,
                'run_key_hash' => $keyHash,
                'source_row_count' => $input['source_row_count'],
                'target_row_count' => $input['target_row_count'],
                'rejected_row_count' => $input['rejected_row_count'],
                'control_count' => $input['control_count'],
                'passed_control_count' => $input['passed_control_count'],
                'blocking_item_count' => $input['blocking_item_count'],
                'relationship_checksum' => $input['relationship_checksum'],
                'money_control_checksum' => $input['money_control_checksum'],
                'report_checksum' => $input['report_checksum'],
                'rollback_checkpoint_checksum' => $input['rollback_checkpoint_checksum'],
                'status' => $passed ? 'passed' : 'blocked',
                'reconciled_at' => $input['reconciled_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if ($passed) {
                DB::table('tenant_import_batches')->where('id', $batchId)->update([
                    'status' => 'completed',
                    'completed_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            $this->receipt($actor, 'import.reconciliation.recorded', 'tenant_import_batch', $batchId, $input['report_checksum']);

            return [
                'data' => DB::table('tenant_import_reconciliation_runs')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }

    private function actorHash(User $actor): string
    {
        return hash('sha256', implode('|', [
            $this->tenantContext->tenantId(),
            (string) $actor->getKey(),
            (string) $actor->email_verified_at?->getTimestamp(),
        ]));
    }

    public function stableActorHash(User $actor): string
    {
        return hash('sha256', implode('|', ['import-actor-v2', $this->tenantContext->tenantId(), (string) $actor->getKey()]));
    }

    private function hash(string $value): string
    {
        return hash('sha256', $this->tenantContext->tenantId().'|'.$value);
    }

    private function receipt(
        User $actor,
        string $eventType,
        string $aggregateType,
        string $aggregateId,
        string $evidenceChecksum,
    ): void {
        DB::table('tenant_import_audit_receipts')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $this->tenantContext->tenantId(),
            'event_type' => $eventType,
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'actor_hash' => $this->actorHash($actor),
            'evidence_checksum' => $evidenceChecksum,
            'occurred_at' => now(),
            'created_at' => now(),
        ]);
    }
}
