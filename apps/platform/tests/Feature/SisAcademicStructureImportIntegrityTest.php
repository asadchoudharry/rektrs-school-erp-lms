<?php

use App\Domain\Sis\Actions\ExecuteSisAcademicStructureImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function sisAcademicStructureCanonicalize(mixed $value): mixed
{
    if (! is_array($value)) {
        return $value;
    }

    if (array_is_list($value)) {
        return array_map(
            fn (mixed $item): mixed => sisAcademicStructureCanonicalize($item),
            $value,
        );
    }

    ksort($value, SORT_STRING);
    foreach ($value as $key => $item) {
        $value[$key] = sisAcademicStructureCanonicalize($item);
    }

    return $value;
}

function sisAcademicStructureChecksum(mixed $value): string
{
    return hash('sha256', json_encode(
        sisAcademicStructureCanonicalize($value),
        JSON_THROW_ON_ERROR
            | JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
            | JSON_PRESERVE_ZERO_FRACTION,
    ));
}

/** @param array<string, mixed> $runtime */
function sisAcademicStructurePlan(array $runtime): array
{
    $sessionRef = hash('sha256', 'smart-school-session-21');
    $classRef = hash('sha256', 'smart-school-class-6');
    $sectionRef = hash('sha256', 'smart-school-section-1');
    $classSectionRef = hash('sha256', 'smart-school-class-section-9');
    $sourceSha = hash('sha256', 'authorized-smart-school-sql');
    $projectionChecksum = hash('sha256', 'pseudonymous-projection');
    $mappingChecksum = hash('sha256', 'approved-structure-mapping');

    $plan = [
        'plan_version' => 'sis-import-plan-v1',
        'source_system' => 'smart_school_7_2',
        'source_sha256' => $sourceSha,
        'projection_checksum' => $projectionChecksum,
        'mapping_checksum' => $mappingChecksum,
        'contains_direct_identifiers' => false,
        'target_context' => [
            'tenant_id' => $runtime['tenant_id'],
            'institution_id' => $runtime['institution_id'],
            'campus_id' => $runtime['campus_id'],
        ],
        'academic_program' => [
            'code' => 'SCHOOL',
            'name' => 'General School',
            'kind' => 'school',
            'status' => 'active',
        ],
        'sessions' => [
            [
                'source_ref' => $sessionRef,
                'target' => [
                    'code' => '2026-27',
                    'name' => '2026-27',
                    'starts_on' => '2026-04-01',
                    'ends_on' => '2027-03-31',
                    'status' => 'active',
                    'is_current' => true,
                ],
            ],
        ],
        'classes' => [
            [
                'source_ref' => $classRef,
                'target' => [
                    'code' => 'G06',
                    'name' => 'Grade 6',
                    'sequence' => 6,
                    'status' => 'active',
                ],
            ],
        ],
        'academic_sections' => [
            [
                'source_ref' => $classSectionRef,
                'source_class_ref' => $classRef,
                'source_section_ref' => $sectionRef,
                'target_class_code' => 'G06',
                'target' => [
                    'code' => 'A',
                    'name' => 'Section A',
                    'capacity' => 40,
                    'status' => 'active',
                ],
            ],
        ],
        'ignored_source_sections' => [],
        'students' => [
            [
                'source_ref' => hash('sha256', 'student-63'),
                'student_number_hash' => hash('sha256', 'ADM-001'),
            ],
            [
                'source_ref' => hash('sha256', 'student-64'),
                'student_number_hash' => hash('sha256', 'ADM-002'),
            ],
        ],
        'enrollments' => [
            [
                'source_ref' => hash('sha256', 'student-session-88'),
                'student_source_ref' => hash('sha256', 'student-63'),
                'source_session_ref' => $sessionRef,
                'target_session_code' => '2026-27',
                'source_class_ref' => $classRef,
                'source_section_ref' => $sectionRef,
                'target_section_key' => 'G06:A',
                'status' => 'active',
            ],
            [
                'source_ref' => hash('sha256', 'student-session-89'),
                'student_source_ref' => hash('sha256', 'student-64'),
                'source_session_ref' => $sessionRef,
                'target_session_code' => '2026-27',
                'source_class_ref' => $classRef,
                'source_section_ref' => $sectionRef,
                'target_section_key' => 'G06:A',
                'status' => 'active',
            ],
        ],
        'control_totals' => [
            'source_sessions' => 1,
            'planned_sessions' => 1,
            'source_classes' => 1,
            'planned_classes' => 1,
            'source_class_sections' => 1,
            'planned_academic_sections' => 1,
            'ignored_standalone_sections' => 0,
            'source_students' => 2,
            'planned_students' => 2,
            'source_enrollments' => 2,
            'planned_enrollments' => 2,
        ],
        'structural_plan_valid' => true,
        'requires_privileged_pii_execution' => true,
    ];

    $plan['plan_checksum'] = sisAcademicStructureChecksum($plan);

    return $plan;
}

/**
 * @param  array<string, mixed>  $runtime
 * @param  array<string, mixed>  $plan
 */
function sisAcademicStructureApprovedBatch(array $runtime, array $plan): string
{
    $templateId = (string) Str::uuid7();
    $batchId = (string) Str::uuid7();
    $schemaSignature = hash('sha256', 'sis-import-template-v1');
    $reportChecksum = hash('sha256', 'sis-import-validation-report');
    $requesterHash = hash('sha256', 'migration-requester');
    $approverHash = hash('sha256', 'migration-approver');

    DB::table('tenant_import_templates')->insert([
        'id' => $templateId,
        'tenant_id' => $runtime['tenant_id'],
        'template_key_hash' => hash('sha256', 'smart-school-sis-v1'),
        'version' => 1,
        'domain' => 'sis',
        'required_columns' => json_encode(['sessions', 'classes', 'class_sections'], JSON_THROW_ON_ERROR),
        'foreign_key_rules' => json_encode(['class_sections' => ['classes', 'sections']], JSON_THROW_ON_ERROR),
        'schema_signature' => $schemaSignature,
        'requested_by_hash' => $requesterHash,
        'approved_by_hash' => $approverHash,
        'approval_evidence_checksum' => hash('sha256', 'template-approval'),
        'status' => 'approved',
        'approved_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $sourceRows =
        count($plan['sessions']) +
        count($plan['classes']) +
        count($plan['academic_sections']) +
        count($plan['students']) +
        count($plan['enrollments']);

    DB::table('tenant_import_batches')->insert([
        'id' => $batchId,
        'tenant_id' => $runtime['tenant_id'],
        'template_id' => $templateId,
        'batch_key_hash' => hash('sha256', 'sis-approved-batch-'.$batchId),
        'source_system' => 'smart_school_7_2',
        'source_fingerprint' => $plan['source_sha256'],
        'source_checksum' => $plan['projection_checksum'],
        'mapping_checksum' => $plan['mapping_checksum'],
        'source_row_count' => $sourceRows,
        'chunk_size' => 500,
        'status' => 'approved',
        'requested_by_hash' => $requesterHash,
        'approved_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('tenant_import_validation_runs')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $runtime['tenant_id'],
        'batch_id' => $batchId,
        'validation_key_hash' => hash('sha256', 'sis-validation-'.$batchId),
        'valid_row_count' => $sourceRows,
        'invalid_row_count' => 0,
        'duplicate_row_count' => 0,
        'orphan_row_count' => 0,
        'blocking_item_count' => 0,
        'schema_signature' => $schemaSignature,
        'report_checksum' => $reportChecksum,
        'error_artifact_checksum' => null,
        'status' => 'passed',
        'recorded_by_hash' => $requesterHash,
        'validated_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('tenant_import_batch_approvals')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $runtime['tenant_id'],
        'batch_id' => $batchId,
        'validation_report_checksum' => $reportChecksum,
        'requested_by_hash' => $requesterHash,
        'approved_by_hash' => $approverHash,
        'approval_evidence_checksum' => $plan['plan_checksum'],
        'approved_at' => now(),
        'created_at' => now(),
    ]);

    return $batchId;
}

/** @param array<string, mixed> $runtime */
function sisAcademicStructureImportWorker(array $runtime)
{
    $actor = $runtime['actor'];
    $actor->forceFill([
        'platform_role' => 'platform_import_worker',
        'status' => 'active',
        'email_verified_at' => now(),
        'platform_mfa_verified_at' => now(),
    ])->save();

    return $actor->refresh();
}

/** @param array<string, mixed> $runtime */
function clearDefaultAcademicStructure(array $runtime): void
{
    activateTestTenantContext($runtime);
    DB::table('academic_sections')->delete();
    DB::table('academic_classes')->delete();
    DB::table('academic_programs')->delete();
    DB::table('academic_sessions')->delete();
}

it('preflights, commits and exactly replays the governed academic structure stage', function (): void {
    $runtime = runtimeTenantContext('sis-structure-executor');
    clearDefaultAcademicStructure($runtime);
    $actor = sisAcademicStructureImportWorker($runtime);
    $plan = sisAcademicStructurePlan($runtime);
    $batchId = sisAcademicStructureApprovedBatch($runtime, $plan);
    $executor = app(ExecuteSisAcademicStructureImport::class);

    $preflight = $executor->preflight($actor, $batchId, $plan);

    expect($preflight['ready'])->toBeTrue()
        ->and($preflight['actions']['program']['mode'])->toBe('create')
        ->and($preflight['actions']['sessions'][0]['mode'])->toBe('create');

    $first = $executor->execute($actor, $batchId, $plan);

    expect($first['replayed'])->toBeFalse()
        ->and($first['structural_source_rows'])->toBe(3)
        ->and($first['receipt']['program']['mode'])->toBe('create')
        ->and($first['receipt']['sessions'][0]['mode'])->toBe('create')
        ->and($first['receipt']['classes'][0]['mode'])->toBe('create')
        ->and($first['receipt']['academic_sections'][0]['mode'])->toBe('create');

    expect(DB::table('academic_programs')->count())->toBe(1)
        ->and(DB::table('academic_sessions')->count())->toBe(1)
        ->and(DB::table('academic_classes')->count())->toBe(1)
        ->and(DB::table('academic_sections')->count())->toBe(1)
        ->and(DB::table('legacy_record_links')->where('migration_batch_id', $batchId)->count())->toBe(4)
        ->and(DB::table('tenant_import_chunks')->where('batch_id', $batchId)->count())->toBe(1)
        ->and(DB::table('tenant_import_batches')->where('id', $batchId)->value('status'))->toBe('running')
        ->and(DB::table('audit_events')
            ->where('action', 'sis.migration.academic_structure.executed')
            ->where('aggregate_id', $batchId)
            ->count())->toBe(1);

    $replay = $executor->execute($actor, $batchId, $plan);

    expect($replay['replayed'])->toBeTrue()
        ->and($replay['checkpoint_checksum'])->toBe($first['checkpoint_checksum'])
        ->and(DB::table('academic_programs')->count())->toBe(1)
        ->and(DB::table('academic_sessions')->count())->toBe(1)
        ->and(DB::table('academic_classes')->count())->toBe(1)
        ->and(DB::table('academic_sections')->count())->toBe(1)
        ->and(DB::table('legacy_record_links')->where('migration_batch_id', $batchId)->count())->toBe(4)
        ->and(DB::table('tenant_import_chunks')->where('batch_id', $batchId)->count())->toBe(1)
        ->and(DB::table('audit_events')
            ->where('action', 'sis.migration.academic_structure.executed')
            ->where('aggregate_id', $batchId)
            ->count())->toBe(1);
});

it('adopts only exact approved target rows and fails closed on target drift', function (): void {
    $runtime = runtimeTenantContext('sis-structure-adoption');
    clearDefaultAcademicStructure($runtime);
    $actor = sisAcademicStructureImportWorker($runtime);
    $plan = sisAcademicStructurePlan($runtime);
    $batchId = sisAcademicStructureApprovedBatch($runtime, $plan);

    $programId = (string) Str::uuid7();
    DB::table('academic_programs')->insert([
        'id' => $programId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'code' => 'SCHOOL',
        'name' => 'General School',
        'kind' => 'school',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $result = app(ExecuteSisAcademicStructureImport::class)->execute($actor, $batchId, $plan);

    expect($result['receipt']['program']['mode'])->toBe('adopt')
        ->and($result['receipt']['program']['target_id'])->toBe($programId);

    $other = runtimeTenantContext('sis-structure-conflict');
    clearDefaultAcademicStructure($other);
    $otherActor = sisAcademicStructureImportWorker($other);
    $otherPlan = sisAcademicStructurePlan($other);
    $otherBatchId = sisAcademicStructureApprovedBatch($other, $otherPlan);

    DB::table('academic_programs')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $other['tenant_id'],
        'institution_id' => $other['institution_id'],
        'code' => 'SCHOOL',
        'name' => 'Conflicting Program',
        'kind' => 'school',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => app(ExecuteSisAcademicStructureImport::class)
        ->execute($otherActor, $otherBatchId, $otherPlan))
        ->toThrow(ValidationException::class, 'conflicts with the approved SIS import plan');

    expect(DB::table('legacy_record_links')->where('migration_batch_id', $otherBatchId)->count())->toBe(0)
        ->and(DB::table('tenant_import_chunks')->where('batch_id', $otherBatchId)->count())->toBe(0);
});

it('rejects plan checksum drift and target-context drift before durable effects', function (): void {
    $runtime = runtimeTenantContext('sis-structure-plan-drift');
    clearDefaultAcademicStructure($runtime);
    $actor = sisAcademicStructureImportWorker($runtime);
    $plan = sisAcademicStructurePlan($runtime);
    $batchId = sisAcademicStructureApprovedBatch($runtime, $plan);

    $tampered = $plan;
    $tampered['academic_program']['name'] = 'Tampered Program';

    expect(fn () => app(ExecuteSisAcademicStructureImport::class)
        ->execute($actor, $batchId, $tampered))
        ->toThrow(ValidationException::class, 'checksum does not match');

    $recomputedTamper = $plan;
    $recomputedTamper['academic_program']['name'] = 'Recomputed Tampered Program';
    $recomputedTamper['plan_checksum'] = sisAcademicStructureChecksum(
        array_diff_key($recomputedTamper, ['plan_checksum' => true]),
    );

    expect(fn () => app(ExecuteSisAcademicStructureImport::class)
        ->execute($actor, $batchId, $recomputedTamper))
        ->toThrow(ValidationException::class, 'independently approved plan checksum');

    $foreign = $plan;
    $foreign['target_context']['tenant_id'] = (string) Str::uuid7();
    $foreign['plan_checksum'] = sisAcademicStructureChecksum(
        array_diff_key($foreign, ['plan_checksum' => true]),
    );

    expect(fn () => app(ExecuteSisAcademicStructureImport::class)
        ->preflight($actor, $batchId, $foreign))
        ->toThrow(ValidationException::class, 'does not match the active tenant');

    expect(DB::table('legacy_record_links')->where('migration_batch_id', $batchId)->count())->toBe(0)
        ->and(DB::table('tenant_import_chunks')->where('batch_id', $batchId)->count())->toBe(0);
});
