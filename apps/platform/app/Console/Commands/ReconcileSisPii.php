<?php

namespace App\Console\Commands;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Sis\Actions\ExecuteSisPiiImport;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class ReconcileSisPii extends Command
{
    protected $signature = 'sis:reconcile-pii
        {plan : Approved privacy-safe structural plan JSON}
        {bundle : Restricted sealed PII bundle JSON with private file permissions}
        {structure_batch : Executed academic-structure batch UUID}
        {batch : Separately approved PII bundle batch UUID}
        {actor : Authorized reconciliation operator UUID}
        {--record : Record verified reconciliation and complete the PII batch}
        {--expected-plan-checksum= : Required exact plan checksum with --record}
        {--expected-bundle-checksum= : Required exact restricted bundle checksum with --record}';

    protected $description = 'Verify committed Smart School SIS targets and optionally record governed reconciliation.';

    public function handle(TenantContext $context, PostgresTenantScope $databaseScope, ExecuteSisPiiImport $executor): int
    {
        try {
            $bundlePath = (string) $this->argument('bundle');
            if (! is_file($bundlePath) || is_link($bundlePath) || ! is_readable($bundlePath)
                || (fileperms($bundlePath) & 0077) !== 0 || filesize($bundlePath) > 20971520) {
                $this->components->error('A readable regular PII file with mode 0600 and size at most 20 MiB is required.');

                return self::INVALID;
            }
            $planPath = (string) $this->argument('plan');
            if (! is_file($planPath) || ! is_readable($planPath) || filesize($planPath) > 20971520) {
                $this->components->error('A readable approved plan of at most 20 MiB is required.');

                return self::INVALID;
            }
            $plan = json_decode(file_get_contents($planPath), true, flags: JSON_THROW_ON_ERROR);
            $bundle = json_decode(file_get_contents($bundlePath), true, flags: JSON_THROW_ON_ERROR);
            $batchId = (string) $this->argument('batch');
            $structureBatchId = (string) $this->argument('structure_batch');
            $actorId = (string) $this->argument('actor');
            if (! is_array($plan) || ! is_array($bundle) || ! Str::isUuid($batchId)
                || ! Str::isUuid($structureBatchId) || ! Str::isUuid($actorId)) {
                $this->components->error('Valid plan/bundle objects and batch/operator UUIDs are required.');

                return self::INVALID;
            }
            $target = $plan['target_context'] ?? [];
            foreach (['tenant_id', 'institution_id', 'campus_id'] as $field) {
                if (! Str::isUuid((string) ($target[$field] ?? ''))) {
                    $this->components->error('The approved plan requires valid tenant/institution/campus scope.');

                    return self::INVALID;
                }
            }
            $record = (bool) $this->option('record');
            if ($record) {
                foreach (['plan_checksum' => $plan, 'bundle_checksum' => $bundle] as $field => $input) {
                    $expected = (string) $this->option('expected-'.str_replace('_', '-', $field));
                    if (preg_match('/^[a-f0-9]{64}$/', $expected) !== 1 || ! hash_equals((string) ($input[$field] ?? ''), $expected)) {
                        $this->components->error('Recording requires both exact expected approved checksums.');

                        return self::INVALID;
                    }
                }
            }
            $actor = User::query()->find($actorId);
            if ($actor === null) {
                $this->components->error('The import operator is unavailable.');

                return self::INVALID;
            }
            $databaseScope->activate($target['tenant_id']);
            $context->initialize(tenantId: $target['tenant_id'], institutionId: $target['institution_id'], campusId: $target['campus_id']);
            $result = $executor->reconcile($actor, $structureBatchId, $batchId, $plan, $bundle, $record);
        } catch (Throwable $exception) {
            // Query/validation exception messages can contain PII. Retain only a correlation and class.
            $correlation = (string) Str::uuid7();
            Log::error('SIS PII reconciliation failed closed.', ['correlation_id' => $correlation, 'exception_type' => $exception::class]);
            $this->components->error('SIS PII reconciliation failed closed. correlation_id='.$correlation);

            return self::FAILURE;
        } finally {
            $databaseScope->clear();
            $context->clear();
        }

        $this->components->info($record ? 'SIS PII target reconciliation recorded or exact replay verified.' : 'SIS PII targets verified; no receipt was written.');
        foreach (['batch_id', 'bundle_checksum', 'plan_checksum', 'source_row_count', 'target_row_count', 'chunk_count', 'checkpoint_checksum', 'relationship_checksum', 'report_checksum', 'reconciliation_id'] as $field) {
            if ($result[$field] !== null) {
                $this->line($field.'='.$result[$field]);
            }
        }

        return self::SUCCESS;
    }
}
