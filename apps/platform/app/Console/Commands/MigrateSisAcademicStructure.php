<?php

namespace App\Console\Commands;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Sis\Actions\ExecuteSisAcademicStructureImport;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonException;
use Throwable;

final class MigrateSisAcademicStructure extends Command
{
    protected $signature = 'sis:migrate-academic-structure
        {plan : Path to an approved checksum-bound SIS import plan JSON}
        {batch : Approved governed import batch UUID}
        {actor : Platform import worker or super-admin UUID}
        {--execute : Commit the academic structure and checkpoint chunk 1}
        {--expected-plan-checksum= : Exact plan checksum required with --execute}';

    protected $description = 'Preflight or execute the governed Smart School academic-structure migration stage.';

    public function handle(
        TenantContext $context,
        PostgresTenantScope $databaseScope,
        ExecuteSisAcademicStructureImport $executor,
    ): int {
        $planPath = (string) $this->argument('plan');
        $batchId = (string) $this->argument('batch');
        $actorId = (string) $this->argument('actor');

        if (! is_file($planPath) || ! is_readable($planPath)) {
            $this->components->error('The SIS import plan file is not readable.');

            return self::INVALID;
        }

        if (! Str::isUuid($batchId) || ! Str::isUuid($actorId)) {
            $this->components->error('A valid governed import batch UUID and actor UUID are required.');

            return self::INVALID;
        }

        try {
            $plan = json_decode(
                file_get_contents($planPath) ?: '',
                true,
                flags: JSON_THROW_ON_ERROR,
            );
        } catch (JsonException $exception) {
            $this->components->error('The SIS import plan is not valid JSON: '.$exception->getMessage());

            return self::INVALID;
        }

        if (! is_array($plan)) {
            $this->components->error('The SIS import plan must be a JSON object.');

            return self::INVALID;
        }

        $targetContext = $plan['target_context'] ?? null;
        if (! is_array($targetContext)
            || ! Str::isUuid((string) ($targetContext['tenant_id'] ?? ''))
            || ! Str::isUuid((string) ($targetContext['institution_id'] ?? ''))
            || ! Str::isUuid((string) ($targetContext['campus_id'] ?? ''))) {
            $this->components->error('The SIS import plan must contain valid target tenant, institution and campus UUIDs.');

            return self::INVALID;
        }

        $actor = User::query()->find($actorId);
        if ($actor === null) {
            $this->components->error('The migration actor does not exist.');

            return self::INVALID;
        }

        $execute = (bool) $this->option('execute');
        if ($execute) {
            $expectedChecksum = strtolower(trim((string) $this->option('expected-plan-checksum')));
            $planChecksum = strtolower((string) ($plan['plan_checksum'] ?? ''));
            if (preg_match('/^[a-f0-9]{64}$/', $expectedChecksum) !== 1
                || ! hash_equals($planChecksum, $expectedChecksum)) {
                $this->components->error(
                    'Execution requires --expected-plan-checksum matching the exact approved plan checksum.',
                );

                return self::INVALID;
            }
        }

        $databaseScope->activate((string) $targetContext['tenant_id']);

        try {
            $institutionExists = DB::table('institutions')
                ->where('id', (string) $targetContext['institution_id'])
                ->where('tenant_id', (string) $targetContext['tenant_id'])
                ->exists();
            $campusExists = DB::table('campuses')
                ->where('id', (string) $targetContext['campus_id'])
                ->where('tenant_id', (string) $targetContext['tenant_id'])
                ->where('institution_id', (string) $targetContext['institution_id'])
                ->exists();

            if (! $institutionExists || ! $campusExists) {
                $this->components->error('The SIS import plan target tenant/institution/campus hierarchy is invalid.');

                return self::INVALID;
            }

            $context->initialize(
                tenantId: (string) $targetContext['tenant_id'],
                institutionId: (string) $targetContext['institution_id'],
                campusId: (string) $targetContext['campus_id'],
            );

            $result = $execute
                ? $executor->execute($actor, $batchId, $plan)
                : $executor->preflight($actor, $batchId, $plan);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $messages) {
                foreach ($messages as $message) {
                    $this->components->error($message);
                }
            }

            return self::FAILURE;
        } catch (Throwable $exception) {
            report($exception);
            $this->components->error('SIS academic-structure migration failed closed. Review server logs for the correlation error.');

            return self::FAILURE;
        } finally {
            $databaseScope->clear();
            $context->clear();
        }

        $this->components->info(
            $execute
                ? ((bool) ($result['replayed'] ?? false)
                    ? 'SIS academic structure execution replay verified.'
                    : 'SIS academic structure committed and checkpointed.')
                : 'SIS academic structure preflight passed.',
        );
        $this->line('batch_id='.$result['batch_id']);
        $this->line('plan_checksum='.$result['plan_checksum']);
        $this->line('planned_rows='.$result['planned_rows']);
        if (isset($result['structural_source_rows'])) {
            $this->line('structural_source_rows='.$result['structural_source_rows']);
        }
        if (isset($result['checkpoint_checksum'])) {
            $this->line('checkpoint_checksum='.$result['checkpoint_checksum']);
        }

        if (! $execute) {
            $this->warn(
                'Dry-run only. Re-run with --execute and --expected-plan-checksum='.$result['plan_checksum'].' to commit this exact plan.',
            );
        }

        return self::SUCCESS;
    }
}
