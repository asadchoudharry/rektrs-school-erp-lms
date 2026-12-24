<?php

use App\Domain\Sis\Actions\ExecuteSisAcademicStructureImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

require_once __DIR__.'/../Support/SisMigrationFixtures.php';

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
