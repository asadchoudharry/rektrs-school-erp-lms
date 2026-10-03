<?php

namespace App\Domain\Sis\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Imports\GovernedImportOperations;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ExecuteSisPiiImport
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly ExecuteSisAcademicStructureImport $structure,
        private readonly GovernedImportOperations $imports,
    ) {}

    /**
     * @param  array<string, mixed>  $plan
     * @param  array<string, mixed>  $bundle
     * @return array<string, mixed>
     */
    public function preflight(User $actor, string $structureBatchId, string $batchId, array $plan, array $bundle): array
    {
        Gate::forUser($actor)->authorize('platform.imports.execute');

        return DB::transaction(fn (): array => $this->run($actor, $structureBatchId, $batchId, $plan, $bundle, false));
    }

    /**
     * @param  array<string, mixed>  $plan
     * @param  array<string, mixed>  $bundle
     * @return array<string, mixed>
     */
    public function execute(User $actor, string $structureBatchId, string $batchId, array $plan, array $bundle): array
    {
        Gate::forUser($actor)->authorize('platform.imports.execute');

        return DB::transaction(fn (): array => $this->run($actor, $structureBatchId, $batchId, $plan, $bundle, true), attempts: 3);
    }

    /**
     * Verify actual committed targets before recording any governed completion receipt.
     *
     * @param  array<string, mixed>  $plan
     * @param  array<string, mixed>  $bundle
     * @return array<string, mixed>
     */
    public function reconcile(User $actor, string $structureBatchId, string $batchId, array $plan, array $bundle, bool $record = false): array
    {
        Gate::forUser($actor)->authorize('platform.imports.reconcile');

        return DB::transaction(function () use ($actor, $structureBatchId, $batchId, $plan, $bundle, $record): array {
            $verified = $this->run($actor, $structureBatchId, $batchId, $plan, $bundle, false, reconcile: true);
            if (! $verified['replayed'] || $verified['checkpoint_checksum'] === null) {
                $this->reject('Reconciliation requires the complete committed PII target graph.');
            }
            $report = [
                'report_version' => 'sis-pii-target-reconciliation-v1',
                'tenant_id' => $this->context->tenantId(), 'institution_id' => $this->context->institutionId(),
                'campus_id' => $this->context->campusId(), 'batch_id' => $batchId, 'structure_batch_id' => $structureBatchId,
                'bundle_checksum' => $bundle['bundle_checksum'], 'plan_checksum' => $plan['plan_checksum'],
                'source_row_count' => $verified['row_count'], 'target_row_count' => $verified['row_count'],
                'rejected_row_count' => 0, 'control_totals' => $verified['control_totals'],
                'chunk_count' => $verified['chunk_count'], 'checkpoint_checksum' => $verified['checkpoint_checksum'],
                'relationship_checksum' => $verified['relationship_checksum'],
                'controls' => ['households', 'guardians', 'students', 'student_guardian_links', 'enrollments',
                    'owned_links', 'committed_chunks', 'relationship_coverage', 'approval_and_scope'],
            ];
            $report['report_checksum'] = $this->checksum($report);
            $receipt = $record ? $this->imports->reconcile($actor, $batchId, [
                'run_key' => 'sis-pii-targets:'.$batchId.':'.$bundle['bundle_checksum'],
                'source_row_count' => $report['source_row_count'], 'target_row_count' => $report['target_row_count'],
                'rejected_row_count' => 0, 'control_count' => count($report['controls']),
                'passed_control_count' => count($report['controls']), 'blocking_item_count' => 0,
                'relationship_checksum' => $report['relationship_checksum'], 'money_control_checksum' => null,
                'report_checksum' => $report['report_checksum'],
                'rollback_checkpoint_checksum' => $report['checkpoint_checksum'], 'reconciled_at' => now()->toISOString(),
            ]) : null;
            if ($receipt !== null && $receipt['data']->status !== 'passed') {
                $this->reject('The governed reconciliation receipt did not pass.');
            }

            return [...$report, 'ready' => true, 'recorded' => $record,
                'reconciliation_id' => $receipt['data']->id ?? null,
                'reconciliation_replayed' => $receipt['replayed'] ?? false];
        }, attempts: 3);
    }

    /**
     * @param  array<string, mixed>  $plan
     * @param  array<string, mixed>  $bundle
     * @return array<string, mixed>
     */
    private function run(User $actor, string $structureBatchId, string $batchId, array $plan, array $bundle, bool $execute, bool $reconcile = false): array
    {
        if (DB::getDriverName() !== 'pgsql' || ! Str::isUuid($batchId) || $batchId === $structureBatchId) {
            $this->reject('A distinct independently approved PostgreSQL PII import batch is required.');
        }

        // Lock both governed batches before their target graph, just as structure execution does.
        foreach ([$structureBatchId, $batchId] as $id) {
            DB::table('tenant_import_batches')->where('tenant_id', $this->context->tenantId())
                ->where('id', $id)->lockForUpdate()->first();
        }
        $structure = $reconcile
            ? $this->structure->inspectForReconciliation($actor, $structureBatchId, $plan)
            : $this->structure->preflight($actor, $structureBatchId, $plan);
        $structureChunk = DB::table('tenant_import_chunks')->where('tenant_id', $this->context->tenantId())
            ->where('batch_id', $structureBatchId)->where('ordinal', 1)->first();
        if ($structureChunk === null || $structureChunk->status !== 'committed'
            || $structureChunk->chunk_key_hash !== hash('sha256', $this->context->tenantId().'|sis-academic-structure:'.$plan['plan_checksum'])) {
            $this->reject('The academic structure checkpoint must already be committed.');
        }
        foreach ($structure['actions'] as $rows) {
            if (isset($rows['mode'])) {
                $rows = [$rows];
            }
            foreach ($rows as $row) {
                if (($row['mode'] ?? null) !== 'replay') {
                    $this->reject('The approved academic structure must already be committed and linked.');
                }
            }
        }
        foreach (['program' => 'academic_programs', 'sessions' => 'academic_sessions', 'classes' => 'academic_classes', 'academic_sections' => 'academic_sections'] as $key => $table) {
            $targets = $key === 'program' ? [$structure['actions'][$key]] : $structure['actions'][$key];
            DB::table($table)->where('tenant_id', $this->context->tenantId())
                ->whereIn('id', array_column($targets, 'target_id'))->orderBy('id')->lockForUpdate()->get();
        }
        // Revalidate after acquiring hierarchy locks, closing the preflight-to-write race.
        $structure = $reconcile
            ? $this->structure->inspectForReconciliation($actor, $structureBatchId, $plan)
            : $this->structure->preflight($actor, $structureBatchId, $plan);
        $this->validateBundle($plan, $bundle);
        $batch = $this->approvedBatch($actor, $batchId, $bundle, requireExecutorSeparation: ! $reconcile);
        $rows = $this->program($structure, $plan, $bundle, $batchId);

        $existingChunks = DB::table('tenant_import_chunks')->where('tenant_id', $this->context->tenantId())
            ->where('batch_id', $batchId)->orderBy('ordinal')->get();
        $linkedCount = count(array_filter($rows, fn (array $row): bool => $row['linked']));
        $chunkCount = (int) ceil(count($rows) / (int) $batch->chunk_size);
        $replayed = $existingChunks->isNotEmpty();
        if (($replayed && ($linkedCount !== count($rows) || $existingChunks->count() !== $chunkCount))
            || (! $replayed && $linkedCount !== 0)) {
            $this->reject('PII import ownership and checkpoints are incomplete; reconciliation is required.');
        }
        if (($batch->status === 'completed' || $reconcile) && ! $replayed) {
            $this->reject('Completed-batch replay and reconciliation require all committed PII chunks.');
        }
        if ($replayed) {
            $this->assertExactGraph($rows, $batchId, $structureBatchId);
        }

        $receipts = [];
        foreach (array_chunk($rows, (int) $batch->chunk_size) as $index => $chunkRows) {
            $targets = [];
            foreach ($chunkRows as $row) {
                if ($execute && ! $row['linked']) {
                    $data = $row['data'];
                    foreach (['email_ciphertext', 'phone_ciphertext'] as $field) {
                        if (array_key_exists($field, $data) && $data[$field] !== null) {
                            $data[$field] = Crypt::encryptString($data[$field]);
                        }
                    }
                    DB::table($row['table'])->insert([
                        'id' => $row['id'], 'tenant_id' => $this->context->tenantId(),
                        ...$data, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    DB::table('legacy_record_links')->insert([
                        'id' => (string) Str::uuid7(), 'tenant_id' => $this->context->tenantId(),
                        'source_system' => 'smart_school_7_2', 'source_table' => $row['source_table'],
                        'source_id' => $row['source_ref'], 'target_type' => $row['type'],
                        'target_id' => $row['id'], 'migration_batch_id' => $batchId,
                        'metadata' => json_encode([
                            'stage' => 'sis_pii', 'created_by_migration' => true,
                            'bundle_checksum' => $bundle['bundle_checksum'], 'plan_checksum' => $bundle['plan_checksum'],
                            'source_sha256' => $bundle['source_sha256'], 'row_checksum' => $row['checksum'],
                            'structure_batch_id' => $structureBatchId,
                        ], JSON_THROW_ON_ERROR), 'created_at' => now(),
                    ]);
                }
                $targets[] = ['source_table' => $row['source_table'], 'source_ref' => $row['source_ref'], 'target_id' => $row['id']];
            }
            $sourceChecksum = $this->checksum(array_column($chunkRows, 'checksum'));
            $targetChecksum = $this->checksum($targets);
            $checkpoint = hash('sha256', implode('|', [$batchId, $bundle['bundle_checksum'], (string) ($index + 1), $sourceChecksum, $targetChecksum]));
            if ($replayed) {
                $prior = $existingChunks[$index];
                if ($prior->chunk_key_hash !== hash('sha256', $this->context->tenantId().'|sis-pii:'.$batchId.':'.$bundle['bundle_checksum'].':'.($index + 1))
                    || (int) $prior->ordinal !== $index + 1 || $prior->status !== 'committed'
                    || (int) $prior->source_row_count !== count($chunkRows)
                    || (int) $prior->target_row_count !== count($chunkRows) || (int) $prior->rejected_row_count !== 0
                    || $prior->source_checksum !== $sourceChecksum || $prior->target_checksum !== $targetChecksum
                    || $prior->checkpoint_checksum !== $checkpoint) {
                    $this->reject('Persisted PII chunk evidence conflicts with the approved bundle and live targets.');
                }
            }
            if ($execute && ! $replayed) {
                $this->imports->recordChunk($actor, $batchId, [
                    'chunk_key' => 'sis-pii:'.$batchId.':'.$bundle['bundle_checksum'].':'.($index + 1),
                    'ordinal' => $index + 1, 'source_row_count' => count($chunkRows),
                    'target_row_count' => count($chunkRows), 'rejected_row_count' => 0,
                    'source_checksum' => $sourceChecksum, 'target_checksum' => $targetChecksum,
                    'checkpoint_checksum' => $checkpoint, 'executed_at' => now()->toISOString(),
                ]);
            }
            $receipts[] = $checkpoint;
        }

        return [
            'ready' => true, 'executed' => $execute, 'replayed' => $replayed,
            'batch_id' => $batchId, 'structure_batch_id' => $structureBatchId,
            'bundle_checksum' => $bundle['bundle_checksum'], 'plan_checksum' => $plan['plan_checksum'],
            'row_count' => count($rows), 'chunk_count' => $chunkCount,
            // Fresh dry-runs have no durable target IDs and must not claim a target checkpoint.
            'checkpoint_checksum' => $execute || $replayed ? $this->checksum($receipts) : null,
            'control_totals' => $bundle['control_totals'],
            'relationship_checksum' => $replayed ? $this->checksum(array_map(
                fn (array $row): array => ['type' => $row['type'], 'source_ref' => $row['source_ref'],
                    'target_id' => $row['id'], 'row_checksum' => $row['checksum']],
                array_values(array_filter($rows, fn (array $row): bool => in_array($row['table'], ['student_guardians', 'enrollments'], true))),
            )) : null,
        ];
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function assertExactGraph(array $rows, string $batchId, string $structureBatchId): void
    {
        $links = DB::table('legacy_record_links')->where('tenant_id', $this->context->tenantId())
            ->where('migration_batch_id', $batchId)->lockForUpdate()->get();
        if ($links->count() !== count($rows)) {
            $this->reject('PII batch owns unexpected or missing legacy links.');
        }
        foreach ($links as $link) {
            $metadata = json_decode($link->metadata, true, flags: JSON_THROW_ON_ERROR);
            if (($metadata['structure_batch_id'] ?? null) !== $structureBatchId) {
                $this->reject('PII ownership is not bound to the committed structure batch.');
            }
        }
        foreach (['households', 'guardians', 'students', 'student_guardians', 'enrollments'] as $table) {
            $ids = array_column(array_filter($rows, fn (array $row): bool => $row['table'] === $table), 'id');
            $actual = DB::table($table)->where('tenant_id', $this->context->tenantId())->whereIn('id', $ids)->count();
            if ($actual !== count($ids)) {
                $this->reject('PII source rows do not have distinct, existing targets for every collection.');
            }
        }
        $students = array_column(array_filter($rows, fn (array $row): bool => $row['table'] === 'students'), 'id');
        foreach (['student_guardians', 'enrollments'] as $table) {
            $expected = count(array_filter($rows, fn (array $row): bool => $row['table'] === $table));
            $actual = DB::table($table)->where('tenant_id', $this->context->tenantId())->whereIn('student_id', $students)->count();
            if ($actual !== $expected) {
                $this->reject('Imported learner relationships differ from the sealed bundle coverage.');
            }
        }
    }

    /**
     * @param  array<string, mixed>  $plan
     * @param  array<string, mixed>  $bundle
     */
    private function validateBundle(array $plan, array $bundle): void
    {
        $core = $bundle;
        unset($core['bundle_checksum']);
        if (($bundle['bundle_version'] ?? null) !== 'sis-pii-bundle-v1'
            || ($bundle['source_system'] ?? null) !== 'smart_school_7_2'
            || ($bundle['contains_direct_identifiers'] ?? null) !== true
            || ($bundle['handling_classification'] ?? null) !== 'restricted-production-pii'
            || ! is_string($bundle['bundle_checksum'] ?? null)
            || ! hash_equals($bundle['bundle_checksum'], $this->checksum($core))) {
            $this->reject('A checksum-valid restricted SIS PII bundle is required.');
        }
        foreach (['source_sha256', 'projection_checksum', 'mapping_checksum', 'plan_checksum'] as $field) {
            if (($bundle[$field] ?? null) !== ($plan[$field] ?? null)) {
                $this->reject('PII bundle is not bound to the independently approved structural plan and scope.');
            }
        }

        if ($this->checksum($bundle['target_context'] ?? null) !== $this->checksum($plan['target_context'] ?? null)) {
            $this->reject('PII target context differs from the independently approved plan.');
        }

        Validator::make($bundle, [
            'households' => 'required|array|min:1|max:50000', 'guardians' => 'required|array|min:1|max:50000',
            'students' => 'required|array|min:1|max:50000', 'student_guardians' => 'required|array|min:1|max:100000',
            'enrollments' => 'required|array|min:1|max:100000',
            'households.*.source_ref' => 'required|string|max:128|distinct:strict',
            'households.*.display_name' => 'required|string|max:180',
            'households.*.primary_language' => 'present|nullable|string|max:12',
            'households.*.status' => 'required|string|max:24',
            'guardians.*.source_ref' => 'required|string|max:128|distinct:strict',
            'guardians.*.household_source_ref' => 'required|string|max:128',
            'guardians.*.given_name' => 'required|string|max:100', 'guardians.*.family_name' => 'present|nullable|string|max:100',
            'guardians.*.status' => 'required|string|max:24',
            'students.*.source_ref' => 'required|string|max:128|distinct:strict',
            'students.*.household_source_ref' => 'required|string|max:128',
            'students.*.student_number' => 'required|string|max:80|distinct:strict',
            'students.*.given_name' => 'required|string|max:100', 'students.*.middle_name' => 'present|nullable|string|max:100',
            'students.*.family_name' => 'present|nullable|string|max:100',
            'students.*.gender' => 'present|nullable|string|max:40',
            'students.*.date_of_birth' => 'present|nullable|date_format:Y-m-d|before:today',
            'students.*.admitted_on' => 'required|date_format:Y-m-d',
            'students.*.status' => 'required|in:active,inactive,withdrawn,graduated',
            'students.*.student_identity_hash' => 'required|string|regex:/^[a-f0-9]{64}$/|distinct:strict',
            'student_guardians.*.student_source_ref' => 'required|string|max:128',
            'student_guardians.*.guardian_source_ref' => 'required|string|max:128',
            'student_guardians.*.relationship' => 'required|string|max:60',
            'enrollments.*.source_ref' => 'required|string|max:128|distinct:strict',
            'enrollments.*.student_source_ref' => 'required|string|max:128',
            'enrollments.*.status' => 'required|in:active,historical',
            'enrollments.*.roll_number' => 'present|nullable|string|max:60',
            'enrollments.*.started_on' => 'required|date_format:Y-m-d', 'enrollments.*.ended_on' => 'present|nullable|date_format:Y-m-d',
        ])->validate();

        foreach (['households', 'guardians', 'students', 'student_guardians', 'enrollments'] as $collection) {
            $control = $collection === 'student_guardians' ? 'student_guardian_links' : $collection;
            if (($bundle['control_totals'][$control] ?? null) !== count($bundle[$collection])) {
                $this->reject('PII bundle control totals do not match its collections.');
            }
        }
        foreach (['students', 'enrollments'] as $collection) {
            $expected = array_column($plan[$collection], 'source_ref');
            $actual = array_column($bundle[$collection], 'source_ref');
            sort($expected, SORT_STRING);
            sort($actual, SORT_STRING);
            if ($actual !== $expected) {
                $this->reject('PII coverage does not exactly match the approved plan.');
            }
        }
        $studentMap = $this->indexBy($bundle['students'], 'source_ref');
        $guardianMap = $this->indexBy($bundle['guardians'], 'source_ref');
        $householdRefs = array_column($bundle['households'], 'source_ref');
        $linkedGuardians = [];
        $primaries = [];
        $pairs = [];
        foreach ($bundle['student_guardians'] as $row) {
            $student = ($studentMap[$row['student_source_ref']] ?? null);
            $guardian = ($guardianMap[$row['guardian_source_ref']] ?? null);
            if ($student === null || $guardian === null || $student['household_source_ref'] !== $guardian['household_source_ref']) {
                $this->reject('Student/guardian relationship is unresolved or crosses household scope.');
            }
            foreach (['is_primary', 'has_financial_responsibility', 'can_pick_up'] as $field) {
                if (! is_bool($row[$field] ?? null)) {
                    $this->reject('Guardian permissions must be explicit booleans.');
                }
            }
            $pair = $row['student_source_ref'].'|'.$row['guardian_source_ref'];
            if (isset($pairs[$pair])) {
                $this->reject('Student/guardian relationships must be unique.');
            }
            $pairs[$pair] = true;
            $linkedGuardians[] = $row['guardian_source_ref'];
            $primaries[$row['student_source_ref']] = ($primaries[$row['student_source_ref']] ?? 0) + (int) $row['is_primary'];
        }
        $enrollmentsByStudent = [];
        foreach ($bundle['enrollments'] as $row) {
            $enrollmentsByStudent[$row['student_source_ref']][] = $row;
        }
        foreach ($bundle['students'] as $student) {
            if (($primaries[$student['source_ref']] ?? 0) !== 1 || ! in_array($student['household_source_ref'], $householdRefs, true)) {
                $this->reject('Every covered learner requires one primary guardian and an approved household.');
            }
            if ($student['date_of_birth'] !== null && $student['admitted_on'] <= $student['date_of_birth']) {
                $this->reject('Student admission must follow birth.');
            }
            $name = mb_strtolower((string) preg_replace('/\s+/u', ' ', trim(implode(' ', array_filter([
                $student['given_name'], $student['middle_name'], $student['family_name'],
            ], fn ($value): bool => $value !== null && $value !== '')))));
            $identity = hash('sha256', implode('|', [$this->context->tenantId(), $this->context->institutionId(), $name, $student['date_of_birth'] ?? '']));
            if ($identity !== $student['student_identity_hash']) {
                $this->reject('Student identity evidence is inconsistent.');
            }
            $enrollments = $enrollmentsByStudent[$student['source_ref']] ?? [];
            $active = count(array_filter($enrollments, fn (array $row): bool => $row['status'] === 'active')) > 0;
            if (($student['status'] === 'active') !== $active || (in_array($student['status'], ['withdrawn', 'graduated'], true) && $enrollments === [])) {
                $this->reject('Student lifecycle and approved enrollment history conflict.');
            }
            foreach ($enrollments as $row) {
                if ($row['started_on'] < $student['admitted_on']) {
                    $this->reject('Enrollment cannot predate admission.');
                }
            }
        }
        if (array_diff($householdRefs, array_column($bundle['students'], 'household_source_ref')) !== []
            || array_diff(array_column($bundle['guardians'], 'source_ref'), $linkedGuardians) !== []) {
            $this->reject('Unlinked household or guardian PII is not permitted.');
        }
        $contacts = [];
        foreach (['students', 'guardians'] as $collection) {
            foreach ($bundle[$collection] as $row) {
                if ($collection === 'guardians' && $row['email'] === null && $row['phone'] === null) {
                    $this->reject('Guardian contact evidence is required.');
                }
                foreach (['email', 'phone'] as $field) {
                    $value = $row[$field] ?? null;
                    if (! array_key_exists($field, $row) || ! array_key_exists($field.'_hash', $row)
                        || ($value !== null && (! is_string($value) || $value === '' || strlen($value) > 254))
                        || ($row[$field.'_hash'] ?? null) !== ($value === null ? null : hash('sha256', $value))) {
                        $this->reject('Contact evidence is incomplete or inconsistent.');
                    }
                    if ($collection === 'guardians' && $value !== null) {
                        $key = $field.':'.$row[$field.'_hash'];
                        if (isset($contacts[$key])) {
                            $this->reject('Guardian contact ownership requires reconciliation.');
                        }
                        $contacts[$key] = true;
                    }
                }
            }
        }
        $approvedEnrollments = $this->indexBy($plan['enrollments'], 'source_ref');
        $sessions = $this->indexBy($plan['sessions'], 'target.code');
        $activeKeys = [];
        $rollKeys = [];
        foreach ($bundle['enrollments'] as $row) {
            $approved = ($approvedEnrollments[$row['source_ref']] ?? null);
            foreach (['student_source_ref', 'target_session_code', 'target_section_key', 'status'] as $field) {
                if (($row[$field] ?? null) !== ($approved[$field] ?? null)) {
                    $this->reject('Enrollment mapping drifted from the independently approved plan.');
                }
            }
            $session = ($sessions[$row['target_session_code']] ?? null);
            if ($session === null || ($studentMap[$row['student_source_ref']] ?? null) === null
                || $row['started_on'] < $session['target']['starts_on'] || $row['started_on'] > $session['target']['ends_on']
                || ($row['status'] === 'active' && $row['ended_on'] !== null)
                || ($row['status'] === 'historical' && $row['ended_on'] === null)
                || ($row['ended_on'] !== null && ($row['ended_on'] < $row['started_on'] || $row['ended_on'] > $session['target']['ends_on']))) {
                $this->reject('Enrollment lifecycle dates or source references are inconsistent.');
            }
            if ($row['status'] === 'active') {
                $key = $row['student_source_ref'].'|'.$row['target_session_code'];
                $roll = $row['target_session_code'].'|'.$row['target_section_key'].'|'.$row['roll_number'];
                if (isset($activeKeys[$key]) || ($row['roll_number'] !== null && isset($rollKeys[$roll]))) {
                    $this->reject('Active enrollment identity or roll-number collision requires reconciliation.');
                }
                $activeKeys[$key] = true;
                if ($row['roll_number'] !== null) {
                    $rollKeys[$roll] = true;
                }
            }
        }
    }

    /** @param  array<string, mixed>  $bundle */
    private function approvedBatch(User $actor, string $batchId, array $bundle, bool $requireExecutorSeparation = true): \stdClass
    {
        $batch = DB::table('tenant_import_batches')->where('tenant_id', $this->context->tenantId())->where('id', $batchId)->first();
        if ($batch === null) {
            $this->reject('PII batch is unavailable in the active tenant.');
        }
        $template = DB::table('tenant_import_templates')->where('tenant_id', $this->context->tenantId())->where('id', $batch->template_id)->first();
        $validation = DB::table('tenant_import_validation_runs')->where('tenant_id', $this->context->tenantId())->where('batch_id', $batchId)->latest('validated_at')->first();
        $approval = DB::table('tenant_import_batch_approvals')->where('tenant_id', $this->context->tenantId())->where('batch_id', $batchId)->first();
        $actorHash = $this->imports->stableActorHash($actor);
        if ($template === null || $template->domain !== 'sis' || $template->status !== 'approved'
            || $validation === null || $validation->status !== 'passed' || (int) $validation->blocking_item_count !== 0
            || (int) $validation->invalid_row_count !== 0 || (int) $validation->duplicate_row_count !== 0
            || (int) $validation->orphan_row_count !== 0 || (int) $validation->valid_row_count !== array_sum($bundle['control_totals'])
            || $validation->schema_signature !== $template->schema_signature
            || $approval === null || $approval->requested_by_hash === $approval->approved_by_hash
            || $approval->requested_by_hash !== $batch->requested_by_hash
            || $batch->requested_actor_hash === null || $approval->requested_actor_hash !== $batch->requested_actor_hash
            || $approval->approved_actor_hash === null || $approval->requested_actor_hash === $approval->approved_actor_hash
            || ($requireExecutorSeparation && $approval->approved_actor_hash === $actorHash)
            || $approval->validation_report_checksum !== $validation->report_checksum
            || $approval->approval_evidence_checksum !== $bundle['bundle_checksum']
            || $batch->source_system !== 'smart_school_7_2' || $batch->source_fingerprint !== hash('sha256', 'sis-pii-bundle-v1|'.$bundle['source_sha256'].'|'.$bundle['bundle_checksum'])
            || $batch->source_checksum !== $bundle['bundle_checksum'] || $batch->mapping_checksum !== $bundle['plan_checksum']
            || (int) $batch->source_row_count !== array_sum($bundle['control_totals'])
            || ! in_array($batch->status, ['approved', 'running', 'completed'], true)
            || (int) $batch->chunk_size < 1 || (int) $batch->chunk_size > 1000) {
            $this->reject('PII batch requires independent approval of this exact bundle, validation, scope and row controls.');
        }

        return $batch;
    }

    /**
     * @param  array<string, mixed>  $structure
     * @param  array<string, mixed>  $plan
     * @param  array<string, mixed>  $bundle
     * @return list<array<string, mixed>>
     */
    private function program(array $structure, array $plan, array $bundle, string $batchId): array
    {
        $sessions = [];
        $sections = [];
        $sessionTargets = $this->indexBy($structure['actions']['sessions'], 'source_ref');
        $sectionTargets = $this->indexBy($structure['actions']['academic_sections'], 'source_ref');
        foreach ($plan['sessions'] as $row) {
            $sessions[$row['target']['code']] = $sessionTargets[$row['source_ref']]['target_id'];
        }
        foreach ($plan['academic_sections'] as $row) {
            $sections[$row['target_class_code'].':'.$row['target']['code']] = $sectionTargets[$row['source_ref']]['target_id'];
        }
        $locks = [];
        foreach ($bundle['guardians'] as $row) {
            foreach (['email', 'phone'] as $field) {
                if ($row[$field.'_hash'] !== null) {
                    $locks[] = 'guardian-household:'.$field.':'.$this->context->tenantId().':'.$row[$field.'_hash'];
                }
            }
        }
        foreach ($bundle['students'] as $row) {
            $locks[] = 'student-identity:'.$row['student_identity_hash'];
        }
        sort($locks, SORT_STRING);
        foreach (array_unique($locks) as $key) {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$key]);
        }

        $rows = [];
        $households = [];
        $guardians = [];
        $students = [];
        foreach ($bundle['households'] as $row) {
            $item = $this->describe('households', 'household', $row['source_ref'], [
                'institution_id' => $this->context->institutionId(),
                'household_number' => 'MIG-'.substr(hash('sha256', $batchId.'|'.$row['source_ref']), 0, 40),
                'display_name' => $row['display_name'], 'primary_language' => $row['primary_language'], 'status' => $row['status'],
            ], $batchId, $bundle);
            $households[$row['source_ref']] = $item['id'];
            $rows[] = $item;
        }
        foreach ($bundle['guardians'] as $row) {
            $data = $this->personData($row);
            $data['household_id'] = $households[$row['household_source_ref']];
            $item = $this->describe('guardians', 'guardian', $row['source_ref'], $data, $batchId, $bundle);
            $guardians[$row['source_ref']] = $item['id'];
            $rows[] = $item;
        }
        foreach ($bundle['students'] as $row) {
            $data = $this->personData($row);
            foreach (['student_number', 'middle_name', 'date_of_birth', 'gender', 'admitted_on', 'student_identity_hash'] as $field) {
                $data[$field] = $row[$field];
            }
            $data['institution_id'] = $this->context->institutionId();
            $data['household_id'] = $households[$row['household_source_ref']];
            $item = $this->describe('students', 'student', $row['source_ref'], $data, $batchId, $bundle);
            $students[$row['source_ref']] = $item['id'];
            $rows[] = $item;
        }
        foreach ($bundle['student_guardians'] as $row) {
            $data = array_intersect_key($row, array_flip(['relationship', 'is_primary', 'has_financial_responsibility', 'can_pick_up']));
            $data['student_id'] = $students[$row['student_source_ref']];
            $data['guardian_id'] = $guardians[$row['guardian_source_ref']];
            $rows[] = $this->describe('student_guardians', 'student_guardian', hash('sha256', $row['student_source_ref'].'|'.$row['guardian_source_ref']), $data, $batchId, $bundle);
        }
        foreach ($bundle['enrollments'] as $row) {
            if (! isset($sessions[$row['target_session_code']], $sections[$row['target_section_key']])) {
                $this->reject('Enrollment target structure is unresolved.');
            }
            $data = array_intersect_key($row, array_flip(['roll_number', 'status', 'started_on', 'ended_on']));
            $data = [...$data, 'campus_id' => $this->context->campusId(), 'academic_session_id' => $sessions[$row['target_session_code']],
                'academic_section_id' => $sections[$row['target_section_key']], 'student_id' => $students[$row['student_source_ref']], 'version' => 1];
            if ($row['roll_number'] !== null && $row['status'] === 'active') {
                $rollIdentity = hash('sha256', implode('|', [$this->context->tenantId(), $data['academic_session_id'], $data['academic_section_id'], mb_strtolower($row['roll_number'])]));
                DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['enrollment-roll:'.$rollIdentity]);
            }
            $rows[] = $this->describe('enrollments', 'enrollment', $row['source_ref'], $data, $batchId, $bundle, 'student_session');
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function personData(array $row): array
    {
        return ['given_name' => $row['given_name'], 'family_name' => $row['family_name'], 'status' => $row['status'],
            'email_ciphertext' => $row['email'], 'email_hash' => $row['email_hash'],
            'phone_ciphertext' => $row['phone'], 'phone_hash' => $row['phone_hash']];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $bundle
     * @return array<string, mixed>
     */
    private function describe(string $table, string $type, string $sourceRef, array $data, string $batchId, array $bundle, ?string $sourceTable = null): array
    {
        $sourceTable ??= $table;
        $link = DB::table('legacy_record_links')->where('tenant_id', $this->context->tenantId())
            ->where('source_system', 'smart_school_7_2')->where('source_table', $sourceTable)->where('source_id', $sourceRef)->lockForUpdate()->first();
        $checksum = $this->checksum($data);
        $targetId = $link->target_id ?? (string) Str::uuid7();
        if ($link !== null) {
            $metadata = json_decode($link->metadata, true, flags: JSON_THROW_ON_ERROR);
            if ($link->migration_batch_id !== $batchId || $link->target_type !== $type
                || ($metadata['stage'] ?? null) !== 'sis_pii'
                || ($metadata['bundle_checksum'] ?? null) !== $bundle['bundle_checksum']
                || ($metadata['plan_checksum'] ?? null) !== $bundle['plan_checksum']
                || ($metadata['source_sha256'] ?? null) !== $bundle['source_sha256']
                || ($metadata['row_checksum'] ?? null) !== $checksum || ($metadata['created_by_migration'] ?? null) !== true) {
                $this->reject('Legacy PII identity is owned by a different or unverifiable migration effect.');
            }
            $target = DB::table($table)->where('tenant_id', $this->context->tenantId())->where('id', $targetId)->lockForUpdate()->first();
            if ($target === null) {
                $this->reject('Previously linked PII target is missing.');
            }
            foreach ($data as $field => $value) {
                $actual = $target->{$field} ?? null;
                if (in_array($field, ['email_ciphertext', 'phone_ciphertext'], true) && $actual !== null) {
                    $actual = Crypt::decryptString($actual);
                }
                if (is_bool($value)) {
                    $actual = (bool) $actual;
                } elseif (is_int($value)) {
                    $actual = (int) $actual;
                }
                if ($actual !== $value) {
                    $this->reject('Linked PII target drifted; reconcile before replay.');
                }
            }
        } elseif ($table === 'guardians') {
            foreach (['email_hash', 'phone_hash'] as $field) {
                if ($data[$field] !== null && DB::table($table)->where('tenant_id', $this->context->tenantId())->where($field, $data[$field])->exists()) {
                    $this->reject('Existing guardian contact requires explicit reconciliation; automatic adoption is disabled.');
                }
            }
        } elseif ($table === 'students') {
            if (DB::table($table)->where('tenant_id', $this->context->tenantId())->where(function ($query) use ($data): void {
                $query->where('student_number', $data['student_number'])
                    ->orWhere('student_identity_hash', $data['student_identity_hash'])
                    ->orWhere(function ($legacy) use ($data): void {
                        $name = mb_strtolower(trim(implode(' ', array_filter([$data['given_name'], $data['middle_name'], $data['family_name']], fn ($value): bool => $value !== null && $value !== ''))));
                        $legacy->where('institution_id', $data['institution_id'])->where('date_of_birth', $data['date_of_birth'])
                            ->whereRaw("LOWER(TRIM(CONCAT_WS(' ', given_name, middle_name, family_name))) = ?", [$name]);
                    });
            })->exists()) {
                $this->reject('Existing learner identity requires explicit reconciliation; automatic adoption is disabled.');
            }
        } elseif ($table === 'households') {
            if (DB::table($table)->where('tenant_id', $this->context->tenantId())->where('household_number', $data['household_number'])->exists()) {
                $this->reject('Existing household number has no matching migration ownership.');
            }
        } elseif ($table === 'enrollments' && $data['status'] === 'active' && $data['roll_number'] !== null) {
            if (DB::table($table)->where('tenant_id', $this->context->tenantId())
                ->where('academic_session_id', $data['academic_session_id'])->where('academic_section_id', $data['academic_section_id'])
                ->where('roll_number', $data['roll_number'])->where('status', 'active')->whereNull('ended_on')->exists()) {
                $this->reject('Active roll number is already assigned; reconciliation is required.');
            }
        }

        return ['table' => $table, 'type' => $type, 'source_table' => $sourceTable, 'source_ref' => $sourceRef,
            'id' => $targetId, 'data' => $data, 'checksum' => $checksum, 'linked' => $link !== null];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, array<string, mixed>>
     */
    private function indexBy(array $rows, string $key): array
    {
        $indexed = [];
        foreach ($rows as $row) {
            $indexed[(string) data_get($row, $key)] = $row;
        }

        return $indexed;
    }

    private function checksum(mixed $value): string
    {
        return hash('sha256', json_encode($this->canonicalize($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS | JSON_PRESERVE_ZERO_FRACTION));
    }

    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return array_map(fn (mixed $item): mixed => $this->canonicalize($item), $value);
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['sis_pii' => $message]);
    }
}
