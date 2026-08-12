<?php

namespace App\Domain\Sis\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RecordSisMigrationRehearsal
{
    /**
     * @param  array<string, mixed>  $report
     * @return array{batch_id:string,replayed:bool}
     */
    public function handle(User $actor, array $report): array
    {
        Gate::forUser($actor)->authorize('sis.migrations.rehearse');

        if (($report['contains_direct_identifiers'] ?? true) !== false) {
            throw ValidationException::withMessages([
                'contains_direct_identifiers' => 'Only a sanitized rehearsal report may be recorded.',
            ]);
        }

        $fingerprint = (string) ($report['source_fingerprint'] ?? '');
        if (! preg_match('/^[a-f0-9]{64}$/', $fingerprint)) {
            throw ValidationException::withMessages([
                'source_fingerprint' => 'A SHA-256 source fingerprint is required.',
            ]);
        }

        $context = app(TenantContext::class);

        return DB::transaction(function () use ($actor, $context, $fingerprint, $report): array {
            $existing = DB::table('sis_migration_batches')
                ->where('tenant_id', $context->tenantId())
                ->where('source_fingerprint', $fingerprint)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                return ['batch_id' => $existing->id, 'replayed' => true];
            }

            $batchId = (string) Str::uuid7();
            $checks = $report['checks'] ?? [];
            $reviewItems = $report['review_items'] ?? [];
            $hasBlockingIssues = collect($reviewItems)
                ->contains(fn (array $item): bool => ($item['severity'] ?? null) === 'blocking');

            DB::table('sis_migration_batches')->insert([
                'id' => $batchId,
                'tenant_id' => $context->tenantId(),
                'source_name' => $report['source_name'],
                'source_fingerprint' => $fingerprint,
                'sanitized_at' => $report['sanitized_at'],
                'status' => $hasBlockingIssues ? 'blocked' : 'review',
                'expected_counts' => json_encode($report['expected_counts'] ?? [], JSON_THROW_ON_ERROR),
                'observed_counts' => json_encode($report['observed_counts'] ?? [], JSON_THROW_ON_ERROR),
                'review_count' => count($reviewItems),
                'initiated_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($checks as $check) {
                DB::table('sis_reconciliation_checks')->insert([
                    'id' => (string) Str::uuid7(),
                    'tenant_id' => $context->tenantId(),
                    'batch_id' => $batchId,
                    'check_name' => $check['name'],
                    'source_count' => $check['source_count'] ?? null,
                    'target_count' => $check['target_count'] ?? null,
                    'difference' => $check['difference'] ?? null,
                    'status' => $check['status'],
                    'details' => json_encode($check['details'] ?? [], JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                ]);
            }

            foreach ($reviewItems as $item) {
                DB::table('sis_migration_review_items')->insert([
                    'id' => (string) Str::uuid7(),
                    'tenant_id' => $context->tenantId(),
                    'batch_id' => $batchId,
                    'severity' => $item['severity'],
                    'issue_type' => $item['issue_type'],
                    'source_table' => $item['source_table'],
                    'source_id' => $item['source_id'] ?? null,
                    'payload' => json_encode($item['payload'] ?? [], JSON_THROW_ON_ERROR),
                    'resolution_status' => 'open',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'sis.migration.rehearsal.recorded',
                'aggregate_type' => 'sis_migration_batch',
                'aggregate_id' => $batchId,
                'after' => [
                    'source_fingerprint' => $fingerprint,
                    'status' => $hasBlockingIssues ? 'blocked' : 'review',
                    'check_count' => count($checks),
                    'review_count' => count($reviewItems),
                ],
                'occurred_at' => now(),
            ]);

            return ['batch_id' => $batchId, 'replayed' => false];
        }, attempts: 3);
    }
}
