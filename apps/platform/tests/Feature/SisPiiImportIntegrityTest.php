<?php

use App\Domain\Sis\Actions\ExecuteSisAcademicStructureImport;
use App\Domain\Sis\Actions\ExecuteSisPiiImport;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

require_once __DIR__.'/../Support/SisMigrationFixtures.php';

function sisPiiBundle(array $runtime, array $plan): array
{
    $households = [];
    $guardians = [];
    $students = [];
    $relationships = [];
    $enrollments = [];
    foreach ($plan['students'] as $index => $student) {
        $householdRef = hash('sha256', 'household-'.$index);
        $guardianRef = hash('sha256', 'guardian-'.$index);
        $name = 'Synthetic Learner '.$index;
        $email = 'synthetic-guardian-'.$index.'@example.test';
        $households[] = ['source_ref' => $householdRef, 'display_name' => 'Synthetic Family '.$index, 'primary_language' => 'en', 'status' => 'active'];
        $guardians[] = ['source_ref' => $guardianRef, 'household_source_ref' => $householdRef,
            'given_name' => 'Synthetic', 'family_name' => 'Guardian '.$index, 'email' => $email, 'email_hash' => hash('sha256', $email),
            'phone' => null, 'phone_hash' => null, 'status' => 'active'];
        $students[] = ['source_ref' => $student['source_ref'], 'household_source_ref' => $householdRef,
            'student_number' => 'LEGACY-00'.($index + 1), 'given_name' => 'Synthetic', 'middle_name' => null,
            'family_name' => 'Learner '.$index, 'date_of_birth' => '2015-05-20', 'gender' => null,
            'email' => null, 'email_hash' => null, 'phone' => null, 'phone_hash' => null,
            'student_identity_hash' => hash('sha256', implode('|', [$runtime['tenant_id'], $runtime['institution_id'], strtolower($name), '2015-05-20'])),
            'admitted_on' => '2026-04-01', 'status' => 'active'];
        $relationships[] = ['student_source_ref' => $student['source_ref'], 'guardian_source_ref' => $guardianRef,
            'relationship' => 'guardian', 'is_primary' => true, 'has_financial_responsibility' => false, 'can_pick_up' => false];
        $approved = $plan['enrollments'][$index];
        $enrollments[] = ['source_ref' => $approved['source_ref'], 'student_source_ref' => $student['source_ref'],
            'target_session_code' => $approved['target_session_code'], 'target_section_key' => $approved['target_section_key'],
            'roll_number' => (string) ($index + 1), 'status' => 'active', 'started_on' => '2026-04-01', 'ended_on' => null];
    }
    $bundle = ['bundle_version' => 'sis-pii-bundle-v1', 'source_system' => 'smart_school_7_2',
        'source_sha256' => $plan['source_sha256'], 'projection_checksum' => $plan['projection_checksum'],
        'mapping_checksum' => $plan['mapping_checksum'], 'plan_checksum' => $plan['plan_checksum'], 'target_context' => $plan['target_context'],
        'contains_direct_identifiers' => true, 'handling_classification' => 'restricted-production-pii',
        'households' => $households, 'guardians' => $guardians, 'students' => $students, 'student_guardians' => $relationships, 'enrollments' => $enrollments,
        'control_totals' => ['households' => 2, 'guardians' => 2, 'students' => 2, 'student_guardian_links' => 2, 'enrollments' => 2]];
    $bundle['bundle_checksum'] = sisAcademicStructureChecksum($bundle);

    return $bundle;
}

function sisPiiFixture(string $label): array
{
    $runtime = runtimeTenantContext($label);
    clearDefaultAcademicStructure($runtime);
    $actor = sisAcademicStructureImportWorker($runtime);
    $plan = sisAcademicStructurePlan($runtime);
    $structureBatch = sisAcademicStructureApprovedBatch($runtime, $plan);
    app(ExecuteSisAcademicStructureImport::class)->execute($actor, $structureBatch, $plan);
    $bundle = sisPiiBundle($runtime, $plan);
    $batch = sisAcademicStructureApprovedBatch($runtime, $plan);
    DB::table('tenant_import_batches')->where('id', $batch)->update([
        'source_checksum' => $bundle['bundle_checksum'], 'mapping_checksum' => $plan['plan_checksum'], 'source_row_count' => 10, 'chunk_size' => 3,
    ]);
    DB::table('tenant_import_validation_runs')->where('batch_id', $batch)->update(['valid_row_count' => 10]);
    DB::table('tenant_import_batch_approvals')->where('batch_id', $batch)->update(['approval_evidence_checksum' => $bundle['bundle_checksum']]);

    return compact('runtime', 'actor', 'plan', 'structureBatch', 'bundle', 'batch');
}

function sisPiiExecute(array $fixture, bool $execute = true): array
{
    $action = app(ExecuteSisPiiImport::class);

    return $execute
        ? $action->execute($fixture['actor'], $fixture['structureBatch'], $fixture['batch'], $fixture['plan'], $fixture['bundle'])
        : $action->preflight($fixture['actor'], $fixture['structureBatch'], $fixture['batch'], $fixture['plan'], $fixture['bundle']);
}

it('preflights without writing and commits encrypted, separately approved PII with stable exact replay', function (): void {
    $f = sisPiiFixture('pii-exact-replay');
    $before = DB::table('audit_events')->count();
    $preflight = sisPiiExecute($f, false);
    expect($preflight['ready'])->toBeTrue()->and($preflight['checkpoint_checksum'])->toBeNull()
        ->and(DB::table('students')->count())->toBe(0)->and(DB::table('households')->count())->toBe(0)
        ->and(DB::table('audit_events')->count())->toBe($before);
    $first = sisPiiExecute($f);
    expect($first['row_count'])->toBe(10)->and($first['chunk_count'])->toBe(4)->and($first['replayed'])->toBeFalse();
    $guardian = DB::table('guardians')->first();
    expect($guardian->email_ciphertext)->not->toBe($f['bundle']['guardians'][0]['email']);
    expect(Crypt::decryptString($guardian->email_ciphertext))->toBe($f['bundle']['guardians'][0]['email']);
    expect((bool) DB::table('student_guardians')->first()->can_pick_up)->toBeFalse();
    $auditCount = DB::table('audit_events')->count();
    $links = DB::table('legacy_record_links')->where('migration_batch_id', $f['batch'])->count();
    $replay = sisPiiExecute($f);
    expect($replay['replayed'])->toBeTrue()->and($replay['checkpoint_checksum'])->toBe($first['checkpoint_checksum'])
        ->and(DB::table('audit_events')->count())->toBe($auditCount)
        ->and(DB::table('legacy_record_links')->where('migration_batch_id', $f['batch'])->count())->toBe($links)
        ->and(DB::table('students')->count())->toBe(2);
    $evidence = json_encode([$first, DB::table('tenant_import_chunks')->get(), DB::table('legacy_record_links')->where('migration_batch_id', $f['batch'])->get()]);
    expect($evidence)->not->toContain('Synthetic')->not->toContain('@example.test');
});

it('rejects source-only plan approval and checksum-mutated PII before writes', function (): void {
    $f = sisPiiFixture('pii-approval-drift');
    DB::table('tenant_import_batch_approvals')->where('batch_id', $f['batch'])->update(['approval_evidence_checksum' => $f['plan']['plan_checksum']]);
    expect(fn () => sisPiiExecute($f))->toThrow(ValidationException::class);
    $f['bundle']['students'][0]['given_name'] = 'Changed';
    expect(fn () => sisPiiExecute($f))->toThrow(ValidationException::class);
    expect(DB::table('students')->count())->toBe(0);
});

it('rejects an unauthorized actor at both preflight and execution', function (): void {
    $f = sisPiiFixture('pii-denied-actor');
    $f['actor']->forceFill(['platform_role' => null])->save();
    expect(fn () => sisPiiExecute($f, false))->toThrow(AuthorizationException::class);
    expect(fn () => sisPiiExecute($f))->toThrow(AuthorizationException::class);
});

it('rejects self approval, approver execution and validation drift', function (): void {
    $f = sisPiiFixture('pii-independent-approval');
    $actorHash = hash('sha256', implode('|', [$f['runtime']['tenant_id'], (string) $f['actor']->getKey(), (string) $f['actor']->email_verified_at->getTimestamp()]));
    DB::table('tenant_import_batch_approvals')->where('batch_id', $f['batch'])->update(['approved_by_hash' => $actorHash]);
    expect(fn () => sisPiiExecute($f))->toThrow(ValidationException::class);
    DB::table('tenant_import_batch_approvals')->where('batch_id', $f['batch'])->update(['approved_by_hash' => hash('sha256', 'migration-requester')]);
    expect(fn () => sisPiiExecute($f))->toThrow(ValidationException::class);
    DB::table('tenant_import_batch_approvals')->where('batch_id', $f['batch'])->update(['approved_by_hash' => hash('sha256', 'migration-approver')]);
    DB::table('tenant_import_validation_runs')->where('batch_id', $f['batch'])->update(['blocking_item_count' => 1]);
    expect(fn () => sisPiiExecute($f))->toThrow(ValidationException::class);
});

it('requires a committed academic structure checkpoint and rejects target drift on replay', function (): void {
    $f = sisPiiFixture('pii-target-drift');
    sisPiiExecute($f);
    DB::table('students')->update(['given_name' => 'Changed']);
    expect(fn () => sisPiiExecute($f))->toThrow(ValidationException::class);
    DB::table('tenant_import_chunks')->where('batch_id', $f['structureBatch'])->delete();
    expect(fn () => sisPiiExecute($f, false))->toThrow(ValidationException::class);
});

it('rolls back every PII row, link, audit and chunk if a late insert fails', function (): void {
    $f = sisPiiFixture('pii-atomic-failure');
    $auditCount = DB::table('audit_events')->count();
    DB::statement("CREATE FUNCTION sis_test_reject_enrollment() RETURNS trigger LANGUAGE plpgsql AS 'BEGIN RAISE EXCEPTION ''synthetic late failure''; END;'");
    DB::statement('CREATE TRIGGER sis_test_reject_enrollment BEFORE INSERT ON enrollments FOR EACH ROW EXECUTE FUNCTION sis_test_reject_enrollment()');
    try {
        expect(fn () => sisPiiExecute($f))->toThrow(\Illuminate\Database\QueryException::class);
        expect(DB::table('households')->count())->toBe(0)->and(DB::table('guardians')->count())->toBe(0)
            ->and(DB::table('students')->count())->toBe(0)->and(DB::table('student_guardians')->count())->toBe(0)
            ->and(DB::table('tenant_import_chunks')->where('batch_id', $f['batch'])->count())->toBe(0)
            ->and(DB::table('legacy_record_links')->where('migration_batch_id', $f['batch'])->count())->toBe(0)
            ->and(DB::table('audit_events')->count())->toBe($auditCount);
    } finally {
        DB::statement('DROP TRIGGER sis_test_reject_enrollment ON enrollments');
        DB::statement('DROP FUNCTION sis_test_reject_enrollment()');
    }
});

it('makes imported PII invisible to another tenant and rejects foreign-context execution', function (): void {
    $f = sisPiiFixture('pii-tenant-owner');
    sisPiiExecute($f);
    $other = runtimeTenantContext('pii-tenant-other');
    activateTestTenantContext($other);
    expect(DB::table('students')->where('tenant_id', $f['runtime']['tenant_id'])->count())->toBe(0)
        ->and(DB::table('guardians')->where('tenant_id', $f['runtime']['tenant_id'])->count())->toBe(0);
    expect(fn () => sisPiiExecute($f))->toThrow(ValidationException::class);
});

it('runs the operator command dry-run first with private output and both checksum guards', function (): void {
    $f = sisPiiFixture('pii-private-command');
    $planPath = tempnam(sys_get_temp_dir(), 'sis-plan-');
    $bundlePath = tempnam(sys_get_temp_dir(), 'sis-bundle-');
    file_put_contents($planPath, json_encode($f['plan'], JSON_THROW_ON_ERROR));
    file_put_contents($bundlePath, json_encode($f['bundle'], JSON_THROW_ON_ERROR));
    chmod($bundlePath, 0600);
    $args = ['plan' => $planPath, 'bundle' => $bundlePath, 'structure_batch' => $f['structureBatch'], 'batch' => $f['batch'], 'actor' => $f['actor']->getKey()];
    try {
        $this->artisan('sis:migrate-pii', $args)->expectsOutputToContain('no rows were written')->assertExitCode(0);
        activateTestTenantContext($f['runtime']);
        expect(DB::table('students')->count())->toBe(0);
        $this->artisan('sis:migrate-pii', [...$args, '--execute' => true])->assertExitCode(2);
        chmod($bundlePath, 0644);
        clearstatcache(true, $bundlePath);
        $this->artisan('sis:migrate-pii', $args)->assertExitCode(2);
    } finally {
        unlink($planPath);
        unlink($bundlePath);
    }
});
