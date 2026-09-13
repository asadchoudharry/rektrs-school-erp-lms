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
        $reportChecksum = $this->reportChecksum($report);

        return DB::transaction(function () use ($actor, $context, $fingerprint, $report, $reportChecksum): array {
            $tenantId = $context->tenantId();
            $this->advisoryLock("sis-migration-rehearsal:{$tenantId}:{$fingerprint}");

            $existing = DB::table('sis_migration_batches')
                ->where('tenant_id', $tenantId)
                ->where('source_fingerprint', $fingerprint)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                $receipt = AuditEvent::query()
                    ->where('tenant_id', $tenantId)
                    ->where('action', 'sis.migration.rehearsal.recorded')
                    ->where('aggregate_type', 'sis_migration_batch')
                    ->where('aggregate_id', $existing->id)
                    ->orderByDesc('occurred_at')
                    ->first();
                $recordedEvidence = $receipt?->getAttribute('after');
                $recordedChecksum = is_array($recordedEvidence)
                    ? ($recordedEvidence['report_checksum'] ?? null)
                    : null;

                if (! is_string($recordedChecksum)
                    || ! hash_equals($recordedChecksum, $reportChecksum)
                    || (string) $existing->initiated_by !== (string) $actor->getKey()) {
                    throw ValidationException::withMessages([
                        'source_fingerprint' => 'Migration rehearsal replay does not match the original report evidence or actor.',
                    ]);
                }

                return ['batch_id' => $existing->id, 'replayed' => true];
            }

            $batchId = (string) Str::uuid7();
            $checks = $report['checks'] ?? [];
            $reviewItems = $report['review_items'] ?? [];
            $hasBlockingIssues = collect($reviewItems)
                ->contains(fn (array $item): bool => ($item['severity'] ?? null) === 'blocking');

            DB::table('sis_migration_batches')->insert([
                'id' => $batchId,
                'tenant_id' => $tenantId,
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
                    'tenant_id' => $tenantId,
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
                    'tenant_id' => $tenantId,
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
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'sis.migration.rehearsal.recorded',
                'aggregate_type' => 'sis_migration_batch',
                'aggregate_id' => $batchId,
                'after' => [
                    'source_fingerprint' => $fingerprint,
                    'report_checksum' => $reportChecksum,
                    'status' => $hasBlockingIssues ? 'blocked' : 'review',
                    'check_count' => count($checks),
                    'review_count' => count($reviewItems),
                ],
                'occurred_at' => now(),
            ]);

            return ['batch_id' => $batchId, 'replayed' => false];
        }, attempts: 3);
    }

    /** @param array<string, mixed> $report */
    private function reportChecksum(array $report): string
    {
        return hash('sha256', json_encode(
            $this->canonicalize($report),
            JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION,
        ));
    }

    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->canonicalize($item), $value);
        }

        ksort($value, SORT_STRING);
        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalize($item);
        }

        return $value;
    }

    private function advisoryLock(string $key): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$key]);
        }
    }
}
