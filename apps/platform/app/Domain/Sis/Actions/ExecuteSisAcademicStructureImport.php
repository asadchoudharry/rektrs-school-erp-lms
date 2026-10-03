<?php

namespace App\Domain\Sis\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Academics\Support\CurrentAcademicSessionLock;
use App\Domain\Imports\GovernedImportOperations;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ExecuteSisAcademicStructureImport
{
    private readonly TenantContext $tenantContext;

    private readonly GovernedImportOperations $imports;

    private readonly CurrentAcademicSessionLock $currentSessionLock;

    public function __construct(
        TenantContext $tenantContext,
        GovernedImportOperations $imports,
        CurrentAcademicSessionLock $currentSessionLock,
    ) {
        $this->tenantContext = $tenantContext;
        $this->imports = $imports;
        $this->currentSessionLock = $currentSessionLock;
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return array<string, mixed>
     */
    public function preflight(User $actor, string $batchId, array $plan): array
    {
        Gate::forUser($actor)->authorize('platform.imports.execute');

        $validated = $this->validatePlanAndBatch($batchId, $plan);

        return [
            ...$validated,
            'actions' => $this->inspectTargets($batchId, $plan),
            'ready' => true,
        ];
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return array<string, mixed>
     */
    public function inspectForReconciliation(User $actor, string $batchId, array $plan): array
    {
        Gate::forUser($actor)->authorize('platform.imports.reconcile');

        return [
            ...$this->validatePlanAndBatch($batchId, $plan),
            'actions' => $this->inspectTargets($batchId, $plan),
            'ready' => true,
        ];
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return array<string, mixed>
     */
    public function execute(User $actor, string $batchId, array $plan): array
    {
        Gate::forUser($actor)->authorize('platform.imports.execute');

        return DB::transaction(function () use ($actor, $batchId, $plan): array {
            $this->advisoryLock($batchId);
            $validated = $this->validatePlanAndBatch($batchId, $plan, lock: true);

            $program = $this->materializeProgram($batchId, $plan);
            $sessions = $this->materializeSessions($batchId, $plan);
            $classes = $this->materializeClasses($batchId, $plan, $program['target_id']);
            $sections = $this->materializeSections(
                $batchId,
                $plan,
                collect($classes)->keyBy('source_ref')->all(),
            );

            $structuralSourceRows =
                count($plan['sessions']) +
                count($plan['classes']) +
                count($plan['academic_sections']);

            $receipt = [
                'program' => [
                    'target_id' => $program['target_id'],
                    'mode' => $program['mode'],
                ],
                'sessions' => array_map(
                    fn (array $row): array => [
                        'source_ref' => $row['source_ref'],
                        'target_id' => $row['target_id'],
                        'mode' => $row['mode'],
                    ],
                    $sessions,
                ),
                'classes' => array_map(
                    fn (array $row): array => [
                        'source_ref' => $row['source_ref'],
                        'target_id' => $row['target_id'],
                        'mode' => $row['mode'],
                    ],
                    $classes,
                ),
                'academic_sections' => array_map(
                    fn (array $row): array => [
                        'source_ref' => $row['source_ref'],
                        'target_id' => $row['target_id'],
                        'mode' => $row['mode'],
                    ],
                    $sections,
                ),
            ];

            $sourceChecksum = $this->checksum([
                'sessions' => array_map(
                    fn (array $row): array => [
                        'source_ref' => $row['source_ref'],
                        'target' => $row['target'],
                    ],
                    $plan['sessions'],
                ),
                'classes' => array_map(
                    fn (array $row): array => [
                        'source_ref' => $row['source_ref'],
                        'target' => $row['target'],
                    ],
                    $plan['classes'],
                ),
                'academic_sections' => array_map(
                    fn (array $row): array => [
                        'source_ref' => $row['source_ref'],
                        'source_class_ref' => $row['source_class_ref'],
                        'source_section_ref' => $row['source_section_ref'],
                        'target' => $row['target'],
                    ],
                    $plan['academic_sections'],
                ),
            ]);
            $targetChecksum = $this->checksum($this->checkpointReceipt($receipt));
            $checkpointChecksum = hash(
                'sha256',
                implode('|', [
                    $batchId,
                    $plan['plan_checksum'],
                    $sourceChecksum,
                    $targetChecksum,
                ]),
            );

            $chunk = $this->imports->recordChunk($actor, $batchId, [
                'chunk_key' => 'sis-academic-structure:'.$plan['plan_checksum'],
                'ordinal' => 1,
                'source_row_count' => $structuralSourceRows,
                'target_row_count' => $structuralSourceRows,
                'rejected_row_count' => 0,
                'source_checksum' => $sourceChecksum,
                'target_checksum' => $targetChecksum,
                'checkpoint_checksum' => $checkpointChecksum,
                'executed_at' => now()->toISOString(),
            ]);

            if (! $chunk['replayed']) {
                DB::table('audit_events')->insert([
                    'id' => (string) Str::uuid7(),
                    'tenant_id' => $this->tenantContext->tenantId(),
                    'actor_id' => $actor->getKey(),
                    'action' => 'sis.migration.academic_structure.executed',
                    'aggregate_type' => 'tenant_import_batch',
                    'aggregate_id' => $batchId,
                    'after' => json_encode([
                        'plan_checksum' => $plan['plan_checksum'],
                        'source_sha256' => $plan['source_sha256'],
                        'mapping_checksum' => $plan['mapping_checksum'],
                        'structural_source_rows' => $structuralSourceRows,
                        'target_checksum' => $targetChecksum,
                        'checkpoint_checksum' => $checkpointChecksum,
                    ], JSON_THROW_ON_ERROR),
                    'occurred_at' => now(),
                    'created_at' => now(),
                ]);
            }

            return [
                ...$validated,
                'replayed' => (bool) $chunk['replayed'],
                'structural_source_rows' => $structuralSourceRows,
                'target_checksum' => $targetChecksum,
                'checkpoint_checksum' => $checkpointChecksum,
                'receipt' => $receipt,
            ];
        }, attempts: 3);
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return array<string, mixed>
     */
    private function validatePlanAndBatch(
        string $batchId,
        array $plan,
        bool $lock = false,
    ): array {
        if (! Str::isUuid($batchId)) {
            throw ValidationException::withMessages([
                'batch' => 'A valid governed import batch UUID is required.',
            ]);
        }

        foreach ([
            'source_sha256',
            'projection_checksum',
            'mapping_checksum',
            'plan_checksum',
        ] as $hashField) {
            if (! isset($plan[$hashField])
                || ! is_string($plan[$hashField])
                || preg_match('/^[a-f0-9]{64}$/', $plan[$hashField]) !== 1) {
                throw ValidationException::withMessages([
                    'plan' => "SIS import plan {$hashField} must be a SHA-256 checksum.",
                ]);
            }
        }

        if (($plan['plan_version'] ?? null) !== 'sis-import-plan-v1'
            || ($plan['source_system'] ?? null) !== 'smart_school_7_2'
            || ($plan['contains_direct_identifiers'] ?? true) !== false
            || ($plan['structural_plan_valid'] ?? false) !== true) {
            throw ValidationException::withMessages([
                'plan' => 'Only a validated privacy-safe SIS import plan v1 may execute.',
            ]);
        }

        $planForChecksum = $plan;
        unset($planForChecksum['plan_checksum']);
        $computedPlanChecksum = $this->checksum($planForChecksum);
        if (! hash_equals($plan['plan_checksum'], $computedPlanChecksum)) {
            throw ValidationException::withMessages([
                'plan_checksum' => 'SIS import plan checksum does not match its canonical content.',
            ]);
        }

        foreach (['sessions', 'classes', 'academic_sections', 'students', 'enrollments'] as $collection) {
            if (! isset($plan[$collection]) || ! is_array($plan[$collection])) {
                throw ValidationException::withMessages([
                    'plan' => "SIS import plan collection {$collection} is required.",
                ]);
            }
        }

        $context = $plan['target_context'] ?? null;
        if (! is_array($context)
            || ($context['tenant_id'] ?? null) !== $this->tenantContext->tenantId()
            || ($context['institution_id'] ?? null) !== $this->tenantContext->institutionId()
            || ($context['campus_id'] ?? null) !== $this->tenantContext->campusId()) {
            throw ValidationException::withMessages([
                'target_context' => 'SIS import plan target context does not match the active tenant/institution/campus.',
            ]);
        }

        $institutionExists = DB::table('institutions')
            ->where('id', $this->tenantContext->institutionId())
            ->where('tenant_id', $this->tenantContext->tenantId())
            ->exists();
        $campusExists = DB::table('campuses')
            ->where('id', $this->tenantContext->campusId())
            ->where('tenant_id', $this->tenantContext->tenantId())
            ->where('institution_id', $this->tenantContext->institutionId())
            ->exists();

        if (! $institutionExists || ! $campusExists) {
            throw ValidationException::withMessages([
                'target_context' => 'SIS import target tenant/institution/campus hierarchy is invalid.',
            ]);
        }

        $totalPlannedRows =
            count($plan['sessions']) +
            count($plan['classes']) +
            count($plan['academic_sections']) +
            count($plan['students']) +
            count($plan['enrollments']);

        $controls = $plan['control_totals'] ?? [];
        $controlMatches =
            ($controls['planned_sessions'] ?? null) === count($plan['sessions'])
            && ($controls['planned_classes'] ?? null) === count($plan['classes'])
            && ($controls['planned_academic_sections'] ?? null) === count($plan['academic_sections'])
            && ($controls['planned_students'] ?? null) === count($plan['students'])
            && ($controls['planned_enrollments'] ?? null) === count($plan['enrollments']);

        if (! $controlMatches) {
            throw ValidationException::withMessages([
                'control_totals' => 'SIS import plan control totals do not match the planned collections.',
            ]);
        }

        $query = DB::table('tenant_import_batches')
            ->where('id', $batchId)
            ->where('tenant_id', $this->tenantContext->tenantId());
        if ($lock) {
            $query->lockForUpdate();
        }
        $batch = $query->first();

        if ($batch === null) {
            throw ValidationException::withMessages([
                'batch' => 'Governed import batch is unavailable in the active tenant.',
            ]);
        }

        $template = DB::table('tenant_import_templates')
            ->where('id', $batch->template_id)
            ->where('tenant_id', $this->tenantContext->tenantId())
            ->first();

        $validation = DB::table('tenant_import_validation_runs')
            ->where('batch_id', $batchId)
            ->where('tenant_id', $this->tenantContext->tenantId())
            ->latest('validated_at')
            ->first();

        $approval = DB::table('tenant_import_batch_approvals')
            ->where('batch_id', $batchId)
            ->where('tenant_id', $this->tenantContext->tenantId())
            ->first();

        $structuralChunk = DB::table('tenant_import_chunks')
            ->where('batch_id', $batchId)
            ->where('tenant_id', $this->tenantContext->tenantId())
            ->where('ordinal', 1)
            ->first();

        if ($template === null
            || $template->domain !== 'sis'
            || $template->status !== 'approved'
            || $validation === null
            || $validation->status !== 'passed'
            || (int) $validation->blocking_item_count !== 0
            || $approval === null
            || ! in_array($batch->status, ['approved', 'running'], true)
            || $batch->source_system !== 'smart_school_7_2'
            || ! hash_equals((string) $batch->source_fingerprint, $plan['source_sha256'])
            || ! hash_equals((string) $batch->source_checksum, $plan['projection_checksum'])
            || ! hash_equals((string) $batch->mapping_checksum, $plan['mapping_checksum'])
            || ! hash_equals((string) $approval->approval_evidence_checksum, $plan['plan_checksum'])
            || (int) $batch->source_row_count !== $totalPlannedRows) {
            throw ValidationException::withMessages([
                'batch' => 'Governed SIS import batch is not approved or does not match the source, projection, mapping, independently approved plan checksum and control totals.',
            ]);
        }

        if ($batch->status === 'running' && $structuralChunk === null) {
            throw ValidationException::withMessages([
                'batch' => 'A running SIS import batch without structural chunk 1 cannot execute this stage.',
            ]);
        }

        return [
            'batch_id' => $batchId,
            'plan_checksum' => $plan['plan_checksum'],
            'source_sha256' => $plan['source_sha256'],
            'mapping_checksum' => $plan['mapping_checksum'],
            'planned_rows' => $totalPlannedRows,
        ];
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return array<string, mixed>
     */
    private function inspectTargets(string $batchId, array $plan): array
    {
        $program = $this->inspectTarget(
            batchId: $batchId,
            sourceTable: '__mapping_academic_program__',
            sourceId: $plan['mapping_checksum'],
            targetType: 'academic_program',
            targetTable: 'academic_programs',
            targetWhere: [
                'institution_id' => $this->tenantContext->institutionId(),
                'code' => $plan['academic_program']['code'],
            ],
            expected: [
                'institution_id' => $this->tenantContext->institutionId(),
                'code' => $plan['academic_program']['code'],
                'name' => $plan['academic_program']['name'],
                'kind' => $plan['academic_program']['kind'],
                'status' => $plan['academic_program']['status'],
            ],
        );

        $this->assertCurrentSessionAvailability($plan['sessions']);

        $sessions = array_map(
            fn (array $row): array => $this->inspectTarget(
                batchId: $batchId,
                sourceTable: 'sessions',
                sourceId: $row['source_ref'],
                targetType: 'academic_session',
                targetTable: 'academic_sessions',
                targetWhere: [
                    'campus_id' => $this->tenantContext->campusId(),
                    'code' => $row['target']['code'],
                ],
                expected: [
                    'institution_id' => $this->tenantContext->institutionId(),
                    'campus_id' => $this->tenantContext->campusId(),
                    'code' => $row['target']['code'],
                    'name' => $row['target']['name'],
                    'starts_on' => $row['target']['starts_on'],
                    'ends_on' => $row['target']['ends_on'],
                    'status' => $row['target']['status'],
                    'is_current' => $row['target']['is_current'],
                ],
            ),
            $plan['sessions'],
        );

        $classes = [];
        foreach ($plan['classes'] as $row) {
            if ($program['target_id'] === null) {
                $this->assertUnlinkedDependentCreate(
                    $batchId,
                    'classes',
                    $row['source_ref'],
                    'academic_class',
                );
                $classes[] = [
                    'source_ref' => $row['source_ref'],
                    'mode' => 'create',
                    'target_id' => null,
                    'target_code' => $row['target']['code'],
                ];

                continue;
            }

            $inspectedClass = $this->inspectTarget(
                batchId: $batchId,
                sourceTable: 'classes',
                sourceId: $row['source_ref'],
                targetType: 'academic_class',
                targetTable: 'academic_classes',
                targetWhere: [
                    'academic_program_id' => $program['target_id'],
                    'code' => $row['target']['code'],
                ],
                expected: [
                    'academic_program_id' => $program['target_id'],
                    'code' => $row['target']['code'],
                    'name' => $row['target']['name'],
                    'sequence' => $row['target']['sequence'],
                    'status' => $row['target']['status'],
                ],
            );
            $classes[] = [
                'target_code' => $row['target']['code'],
                ...$inspectedClass,
            ];
        }

        $classesBySource = collect($classes)->keyBy('source_ref');
        $sections = [];
        foreach ($plan['academic_sections'] as $row) {
            $class = $classesBySource->get($row['source_class_ref']);
            if ($class === null) {
                throw ValidationException::withMessages([
                    'academic_section' => 'Academic section references an unresolved source class.',
                ]);
            }
            if (($class['target_code'] ?? null) !== $row['target_class_code']) {
                throw ValidationException::withMessages([
                    'academic_section' => 'Academic section target class code drifted from the approved class mapping.',
                ]);
            }
            if ($class['target_id'] === null) {
                $this->assertUnlinkedDependentCreate(
                    $batchId,
                    'class_sections',
                    $row['source_ref'],
                    'academic_section',
                );
                $sections[] = [
                    'source_ref' => $row['source_ref'],
                    'mode' => 'create',
                    'target_id' => null,
                    'target_key' => $row['target_class_code'].':'.$row['target']['code'],
                ];

                continue;
            }

            $inspectedSection = $this->inspectTarget(
                batchId: $batchId,
                sourceTable: 'class_sections',
                sourceId: $row['source_ref'],
                targetType: 'academic_section',
                targetTable: 'academic_sections',
                targetWhere: [
                    'campus_id' => $this->tenantContext->campusId(),
                    'academic_class_id' => $class['target_id'],
                    'code' => $row['target']['code'],
                ],
                expected: [
                    'campus_id' => $this->tenantContext->campusId(),
                    'academic_class_id' => $class['target_id'],
                    'code' => $row['target']['code'],
                    'name' => $row['target']['name'],
                    'capacity' => $row['target']['capacity'],
                    'status' => $row['target']['status'],
                ],
            );
            $sections[] = [
                'target_key' => $row['target_class_code'].':'.$row['target']['code'],
                ...$inspectedSection,
            ];
        }

        return [
            'program' => $program,
            'sessions' => $sessions,
            'classes' => $classes,
            'academic_sections' => $sections,
        ];
    }

    /** @param  list<array<string, mixed>>  $sessions */
    private function assertCurrentSessionAvailability(array $sessions): void
    {
        foreach ($sessions as $row) {
            $spec = $row['target'];
            if (($spec['is_current'] ?? false) !== true) {
                continue;
            }

            $otherCurrent = DB::table('academic_sessions')
                ->where('campus_id', $this->tenantContext->campusId())
                ->where('is_current', true)
                ->where('code', '!=', $spec['code'])
                ->first();

            if ($otherCurrent !== null) {
                throw ValidationException::withMessages([
                    'academic_session' => 'Target campus already has a different current session; migration will not silently replace it.',
                ]);
            }
        }
    }

    /**
     * @param  array<string, scalar|null>  $targetWhere
     * @param  array<string, scalar|null>  $expected
     * @return array<string, mixed>
     */
    private function inspectTarget(
        string $batchId,
        string $sourceTable,
        string $sourceId,
        string $targetType,
        string $targetTable,
        array $targetWhere,
        array $expected,
    ): array {
        $link = DB::table('legacy_record_links')
            ->where('source_system', 'smart_school_7_2')
            ->where('source_table', $sourceTable)
            ->where('source_id', $sourceId)
            ->first();

        if ($link !== null) {
            if ($link->migration_batch_id !== $batchId
                || $link->target_type !== $targetType) {
                throw ValidationException::withMessages([
                    'legacy_link' => "Legacy source {$sourceTable}:{$sourceId} is already owned by another migration effect.",
                ]);
            }
            $target = DB::table($targetTable)->where('id', $link->target_id)->first();
            $this->assertExactTarget($target, $expected, $targetType);

            return [
                'source_ref' => $sourceId,
                'mode' => 'replay',
                'target_id' => $link->target_id,
            ];
        }

        $query = DB::table($targetTable);
        foreach ($targetWhere as $field => $value) {
            $query->where($field, $value);
        }
        $target = $query->first();
        if ($target !== null) {
            $this->assertExactTarget($target, $expected, $targetType);

            return [
                'source_ref' => $sourceId,
                'mode' => 'adopt',
                'target_id' => $target->id,
            ];
        }

        return [
            'source_ref' => $sourceId,
            'mode' => 'create',
            'target_id' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return array<string, mixed>
     */
    private function materializeProgram(string $batchId, array $plan): array
    {
        $spec = $plan['academic_program'];

        return $this->materializeTarget(
            batchId: $batchId,
            sourceTable: '__mapping_academic_program__',
            sourceId: $plan['mapping_checksum'],
            targetType: 'academic_program',
            targetTable: 'academic_programs',
            targetWhere: [
                'institution_id' => $this->tenantContext->institutionId(),
                'code' => $spec['code'],
            ],
            expected: [
                'institution_id' => $this->tenantContext->institutionId(),
                'code' => $spec['code'],
                'name' => $spec['name'],
                'kind' => $spec['kind'],
                'status' => $spec['status'],
            ],
            create: [
                'tenant_id' => $this->tenantContext->tenantId(),
                'institution_id' => $this->tenantContext->institutionId(),
                'code' => $spec['code'],
                'name' => $spec['name'],
                'kind' => $spec['kind'],
                'status' => $spec['status'],
            ],
            plan: $plan,
        );
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return list<array<string, mixed>>
     */
    private function materializeSessions(string $batchId, array $plan): array
    {
        foreach ($plan['sessions'] as $row) {
            if (($row['target']['is_current'] ?? false) === true) {
                $this->currentSessionLock->acquire(
                    $this->tenantContext->tenantId(),
                    $this->tenantContext->campusId(),
                );
                break;
            }
        }

        $results = [];
        foreach ($plan['sessions'] as $row) {
            $spec = $row['target'];
            if ($spec['is_current'] === true) {
                $otherCurrent = DB::table('academic_sessions')
                    ->where('campus_id', $this->tenantContext->campusId())
                    ->where('is_current', true)
                    ->where('code', '!=', $spec['code'])
                    ->lockForUpdate()
                    ->first();
                if ($otherCurrent !== null) {
                    throw ValidationException::withMessages([
                        'academic_session' => 'Target campus already has a different current session; migration will not silently replace it.',
                    ]);
                }
            }

            $materializedSession = $this->materializeTarget(
                batchId: $batchId,
                sourceTable: 'sessions',
                sourceId: $row['source_ref'],
                targetType: 'academic_session',
                targetTable: 'academic_sessions',
                targetWhere: [
                    'campus_id' => $this->tenantContext->campusId(),
                    'code' => $spec['code'],
                ],
                expected: [
                    'institution_id' => $this->tenantContext->institutionId(),
                    'campus_id' => $this->tenantContext->campusId(),
                    'code' => $spec['code'],
                    'name' => $spec['name'],
                    'starts_on' => $spec['starts_on'],
                    'ends_on' => $spec['ends_on'],
                    'status' => $spec['status'],
                    'is_current' => $spec['is_current'],
                ],
                create: [
                    'tenant_id' => $this->tenantContext->tenantId(),
                    'institution_id' => $this->tenantContext->institutionId(),
                    'campus_id' => $this->tenantContext->campusId(),
                    'code' => $spec['code'],
                    'name' => $spec['name'],
                    'starts_on' => $spec['starts_on'],
                    'ends_on' => $spec['ends_on'],
                    'status' => $spec['status'],
                    'is_current' => $spec['is_current'],
                ],
                plan: $plan,
            );
            $results[] = [
                'source_ref' => $row['source_ref'],
                ...$materializedSession,
            ];
        }

        return $results;
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return list<array<string, mixed>>
     */
    private function materializeClasses(
        string $batchId,
        array $plan,
        string $programId,
    ): array {
        $results = [];
        foreach ($plan['classes'] as $row) {
            $spec = $row['target'];
            $materializedClass = $this->materializeTarget(
                batchId: $batchId,
                sourceTable: 'classes',
                sourceId: $row['source_ref'],
                targetType: 'academic_class',
                targetTable: 'academic_classes',
                targetWhere: [
                    'academic_program_id' => $programId,
                    'code' => $spec['code'],
                ],
                expected: [
                    'academic_program_id' => $programId,
                    'code' => $spec['code'],
                    'name' => $spec['name'],
                    'sequence' => $spec['sequence'],
                    'status' => $spec['status'],
                ],
                create: [
                    'tenant_id' => $this->tenantContext->tenantId(),
                    'academic_program_id' => $programId,
                    'code' => $spec['code'],
                    'name' => $spec['name'],
                    'sequence' => $spec['sequence'],
                    'status' => $spec['status'],
                ],
                plan: $plan,
            );
            $results[] = [
                'source_ref' => $row['source_ref'],
                ...$materializedClass,
            ];
        }

        return $results;
    }

    /**
     * @param  array<string, mixed>  $plan
     * @param  array<string, array<string, mixed>>  $classesBySource
     * @return list<array<string, mixed>>
     */
    private function materializeSections(
        string $batchId,
        array $plan,
        array $classesBySource,
    ): array {
        $results = [];
        foreach ($plan['academic_sections'] as $row) {
            $class = $classesBySource[$row['source_class_ref']] ?? null;
            if ($class === null) {
                throw ValidationException::withMessages([
                    'academic_section' => 'Academic section references an unresolved source class.',
                ]);
            }
            $spec = $row['target'];
            $materializedSection = $this->materializeTarget(
                batchId: $batchId,
                sourceTable: 'class_sections',
                sourceId: $row['source_ref'],
                targetType: 'academic_section',
                targetTable: 'academic_sections',
                targetWhere: [
                    'campus_id' => $this->tenantContext->campusId(),
                    'academic_class_id' => $class['target_id'],
                    'code' => $spec['code'],
                ],
                expected: [
                    'campus_id' => $this->tenantContext->campusId(),
                    'academic_class_id' => $class['target_id'],
                    'code' => $spec['code'],
                    'name' => $spec['name'],
                    'capacity' => $spec['capacity'],
                    'status' => $spec['status'],
                ],
                create: [
                    'tenant_id' => $this->tenantContext->tenantId(),
                    'campus_id' => $this->tenantContext->campusId(),
                    'academic_class_id' => $class['target_id'],
                    'code' => $spec['code'],
                    'name' => $spec['name'],
                    'capacity' => $spec['capacity'],
                    'status' => $spec['status'],
                ],
                plan: $plan,
            );
            $results[] = [
                'source_ref' => $row['source_ref'],
                ...$materializedSection,
            ];
        }

        return $results;
    }

    /**
     * @param  array<string, scalar|null>  $targetWhere
     * @param  array<string, scalar|null>  $expected
     * @param  array<string, mixed>  $create
     * @param  array<string, mixed>  $plan
     * @return array{target_id:string,mode:string}
     */
    private function materializeTarget(
        string $batchId,
        string $sourceTable,
        string $sourceId,
        string $targetType,
        string $targetTable,
        array $targetWhere,
        array $expected,
        array $create,
        array $plan,
    ): array {
        $link = DB::table('legacy_record_links')
            ->where('source_system', 'smart_school_7_2')
            ->where('source_table', $sourceTable)
            ->where('source_id', $sourceId)
            ->lockForUpdate()
            ->first();

        if ($link !== null) {
            if ($link->migration_batch_id !== $batchId
                || $link->target_type !== $targetType) {
                throw ValidationException::withMessages([
                    'legacy_link' => "Legacy source {$sourceTable}:{$sourceId} is already owned by another migration effect.",
                ]);
            }
            $target = DB::table($targetTable)
                ->where('id', $link->target_id)
                ->lockForUpdate()
                ->first();
            $this->assertExactTarget($target, $expected, $targetType);

            return ['target_id' => $link->target_id, 'mode' => 'replay'];
        }

        $query = DB::table($targetTable);
        foreach ($targetWhere as $field => $value) {
            $query->where($field, $value);
        }
        $target = $query->lockForUpdate()->first();
        $mode = 'adopt';

        if ($target === null) {
            $targetId = (string) Str::uuid7();
            DB::table($targetTable)->insert([
                'id' => $targetId,
                ...$create,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $target = DB::table($targetTable)->where('id', $targetId)->firstOrFail();
            $mode = 'create';
        }

        $this->assertExactTarget($target, $expected, $targetType);

        DB::table('legacy_record_links')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $this->tenantContext->tenantId(),
            'source_system' => 'smart_school_7_2',
            'source_table' => $sourceTable,
            'source_id' => $sourceId,
            'target_type' => $targetType,
            'target_id' => $target->id,
            'migration_batch_id' => $batchId,
            'metadata' => json_encode([
                'plan_checksum' => $plan['plan_checksum'],
                'mapping_checksum' => $plan['mapping_checksum'],
                'source_sha256' => $plan['source_sha256'],
                'created_by_migration' => $mode === 'create',
                'stage' => 'academic_structure',
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);

        return ['target_id' => $target->id, 'mode' => $mode];
    }

    /** @param  array<string, scalar|null>  $expected */
    private function assertExactTarget(
        ?object $target,
        array $expected,
        string $targetType,
    ): void {
        if ($target === null) {
            throw ValidationException::withMessages([
                'target' => "Previously linked {$targetType} target no longer exists.",
            ]);
        }

        foreach ($expected as $field => $expectedValue) {
            $actual = $target->{$field} ?? null;
            if (is_bool($expectedValue)) {
                $actual = (bool) $actual;
            } elseif (is_int($expectedValue)) {
                $actual = $actual === null ? null : (int) $actual;
            } elseif ($expectedValue !== null) {
                $actual = (string) $actual;
            }

            if ($actual !== $expectedValue) {
                throw ValidationException::withMessages([
                    'target' => "Existing {$targetType} conflicts with the approved SIS import plan at {$field}.",
                ]);
            }
        }
    }

    private function assertUnlinkedDependentCreate(
        string $batchId,
        string $sourceTable,
        string $sourceId,
        string $targetType,
    ): void {
        $link = DB::table('legacy_record_links')
            ->where('source_system', 'smart_school_7_2')
            ->where('source_table', $sourceTable)
            ->where('source_id', $sourceId)
            ->first();

        if ($link === null) {
            return;
        }

        if ($link->migration_batch_id !== $batchId || $link->target_type !== $targetType) {
            throw ValidationException::withMessages([
                'legacy_link' => "Legacy source {$sourceTable}:{$sourceId} is already owned by another migration effect.",
            ]);
        }

        throw ValidationException::withMessages([
            'legacy_link' => "Legacy source {$sourceTable}:{$sourceId} is already linked but its approved dependency is not materialized.",
        ]);
    }

    private function advisoryLock(string $batchId): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                ['sis-academic-structure:'.$this->tenantContext->tenantId().':'.$batchId],
            );
        }
    }

    /**
     * Normalize durable target identity for checkpoint evidence.
     *
     * Execution mode is intentionally excluded: create/adopt becomes replay on
     * an exact retry, while the committed target identity must remain stable.
     *
     * @param  array<string, mixed>  $receipt
     * @return array<string, mixed>
     */
    private function checkpointReceipt(array $receipt): array
    {
        return [
            'program' => [
                'target_id' => $receipt['program']['target_id'],
            ],
            'sessions' => array_map(
                fn (array $row): array => [
                    'source_ref' => $row['source_ref'],
                    'target_id' => $row['target_id'],
                ],
                $receipt['sessions'],
            ),
            'classes' => array_map(
                fn (array $row): array => [
                    'source_ref' => $row['source_ref'],
                    'target_id' => $row['target_id'],
                ],
                $receipt['classes'],
            ),
            'academic_sections' => array_map(
                fn (array $row): array => [
                    'source_ref' => $row['source_ref'],
                    'target_id' => $row['target_id'],
                ],
                $receipt['academic_sections'],
            ),
        ];
    }

    private function checksum(mixed $value): string
    {
        return hash('sha256', json_encode(
            $this->canonicalize($value),
            JSON_THROW_ON_ERROR
                | JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
                | JSON_PRESERVE_ZERO_FRACTION,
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
}
