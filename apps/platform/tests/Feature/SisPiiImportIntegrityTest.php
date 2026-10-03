<?php

use App\Domain\Imports\GovernedImportOperations;
use App\Domain\Sis\Actions\ExecuteSisAcademicStructureImport;
use App\Domain\Sis\Actions\ExecuteSisPiiImport;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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

function sisPiiFixture(string $label, bool $longReferences = false): array
{
    $runtime = runtimeTenantContext($label);
    clearDefaultAcademicStructure($runtime);
    $actor = sisAcademicStructureImportWorker($runtime);
    $plan = sisAcademicStructurePlan($runtime);
    $structureBatch = sisAcademicStructureApprovedBatch($runtime, $plan);
    app(ExecuteSisAcademicStructureImport::class)->execute($actor, $structureBatch, $plan);
    $bundle = sisPiiBundle($runtime, $plan);
    if ($longReferences) {
        foreach ($bundle['households'] as &$row) {
            $row['source_ref'] = str_repeat($row['source_ref'], 2);
        }
        unset($row);
        foreach ($bundle['guardians'] as &$row) {
            $row['source_ref'] = str_repeat($row['source_ref'], 2);
            $row['household_source_ref'] = str_repeat($row['household_source_ref'], 2);
        }
        unset($row);
        foreach ($bundle['students'] as &$row) {
            $row['household_source_ref'] = str_repeat($row['household_source_ref'], 2);
        }
        unset($row);
        foreach ($bundle['student_guardians'] as &$row) {
            $row['guardian_source_ref'] = str_repeat($row['guardian_source_ref'], 2);
        }
        unset($row);
        unset($bundle['bundle_checksum']);
        $bundle['bundle_checksum'] = sisAcademicStructureChecksum($bundle);
    }
    $operations = app(GovernedImportOperations::class);
    $actor->forceFill(['platform_role' => 'platform_migration_admin'])->save();
    $templateId = DB::table('tenant_import_batches')->where('id', $structureBatch)->value('template_id');
    $template = DB::table('tenant_import_templates')->where('id', $templateId)->first();
    $created = $operations->createBatch($actor, [
        'template_id' => $templateId, 'batch_key' => 'pii-'.$label, 'source_system' => 'smart_school_7_2',
        'source_fingerprint' => hash('sha256', 'sis-pii-bundle-v1|'.$bundle['source_sha256'].'|'.$bundle['bundle_checksum']),
        'source_checksum' => $bundle['bundle_checksum'], 'mapping_checksum' => $plan['plan_checksum'], 'source_row_count' => 10, 'chunk_size' => 3,
    ]);
    $batch = $created['data']->id;
    $reportChecksum = hash('sha256', 'pii-validation-'.$label);
    $operations->recordValidation($actor, $batch, [
        'validation_key' => 'pii-validation-'.$label, 'valid_row_count' => 10, 'invalid_row_count' => 0,
        'duplicate_row_count' => 0, 'orphan_row_count' => 0, 'blocking_item_count' => 0,
        'schema_signature' => $template->schema_signature, 'report_checksum' => $reportChecksum,
        'error_artifact_checksum' => null, 'validated_at' => now(),
    ]);
    $approver = User::query()->create([
        'name' => 'Synthetic Migration Approver', 'email' => hash('sha256', $label).'@example.test',
        'password' => 'not-used-in-test', 'platform_role' => 'platform_super_admin', 'status' => 'active',
        'email_verified_at' => now(), 'platform_mfa_verified_at' => now(),
    ]);
    $operations->approveBatch($approver, $batch, [
        'validation_report_checksum' => $reportChecksum, 'approval_evidence_checksum' => $bundle['bundle_checksum'],
    ]);
    $actor->forceFill(['platform_role' => 'platform_import_worker'])->save();

    return compact('runtime', 'actor', 'approver', 'plan', 'structureBatch', 'bundle', 'batch');
}

function sisPiiExecute(array $fixture, bool $execute = true): array
{
    $action = app(ExecuteSisPiiImport::class);

    return $execute
        ? $action->execute($fixture['actor'], $fixture['structureBatch'], $fixture['batch'], $fixture['plan'], $fixture['bundle'])
        : $action->preflight($fixture['actor'], $fixture['structureBatch'], $fixture['batch'], $fixture['plan'], $fixture['bundle']);
}

function sisPiiReconcile(array $fixture, bool $record = false): array
{
    return app(ExecuteSisPiiImport::class)->reconcile(
        $fixture['approver'], $fixture['structureBatch'], $fixture['batch'], $fixture['plan'], $fixture['bundle'], $record,
    );
}

it('verifies live PII targets before recording completion and preserves completed-batch replay', function (): void {
    $f = sisPiiFixture('pii-target-reconciliation');
    $imported = sisPiiExecute($f);
    $receipts = DB::table('tenant_import_audit_receipts')->count();
    $dry = sisPiiReconcile($f);
    expect($dry['recorded'])->toBeFalse()->and($dry['source_row_count'])->toBe(10)
        ->and($dry['target_row_count'])->toBe(10)->and($dry['checkpoint_checksum'])->toBe($imported['checkpoint_checksum'])
        ->and(DB::table('tenant_import_reconciliation_runs')->count())->toBe(0)
        ->and(DB::table('tenant_import_audit_receipts')->count())->toBe($receipts)
        ->and(DB::table('tenant_import_batches')->where('id', $f['batch'])->value('status'))->toBe('running');
    $record = sisPiiReconcile($f, true);
    expect($record['recorded'])->toBeTrue()->and($record['report_checksum'])->toBe($dry['report_checksum'])
        ->and(DB::table('tenant_import_batches')->where('id', $f['batch'])->value('status'))->toBe('completed')
        ->and(DB::table('tenant_import_reconciliation_runs')->value('status'))->toBe('passed');
    $receipts = DB::table('tenant_import_audit_receipts')->count();
    expect(sisPiiExecute($f)['replayed'])->toBeTrue();
    $replay = sisPiiReconcile($f, true);
    expect($replay['reconciliation_replayed'])->toBeTrue()->and($replay['reconciliation_id'])->toBe($record['reconciliation_id'])
        ->and(DB::table('tenant_import_reconciliation_runs')->count())->toBe(1)
        ->and(DB::table('tenant_import_audit_receipts')->count())->toBe($receipts)
        ->and(DB::table('students')->count())->toBe(2);
    expect(json_encode([$record, DB::table('tenant_import_reconciliation_runs')->get()]))
        ->not->toContain('Synthetic')->not->toContain('@example.test');
});

it('rejects reconciliation before import and rejects a completed batch without committed targets', function (): void {
    $f = sisPiiFixture('pii-reconciliation-uncommitted');
    expect(fn () => sisPiiReconcile($f, true))->toThrow(ValidationException::class);
    DB::table('tenant_import_batches')->where('id', $f['batch'])->update(['status' => 'completed']);
    expect(fn () => sisPiiExecute($f))->toThrow(ValidationException::class);
    expect(fn () => sisPiiReconcile($f))->toThrow(ValidationException::class);
    expect(DB::table('students')->count())->toBe(0)->and(DB::table('tenant_import_reconciliation_runs')->count())->toBe(0);
});

it('authorizes reconciliation independently from privileged target execution', function (): void {
    $f = sisPiiFixture('pii-reconciliation-roles');
    sisPiiExecute($f);
    expect(fn () => app(ExecuteSisPiiImport::class)->reconcile($f['actor'], $f['structureBatch'], $f['batch'], $f['plan'], $f['bundle'], true))
        ->toThrow(AuthorizationException::class);
    $f['approver']->forceFill(['platform_role' => 'platform_migration_admin'])->save();
    expect(sisPiiReconcile($f)['ready'])->toBeTrue();
    expect(fn () => app(ExecuteSisPiiImport::class)->execute($f['approver'], $f['structureBatch'], $f['batch'], $f['plan'], $f['bundle']))
        ->toThrow(AuthorizationException::class);
    $f['approver']->forceFill(['platform_mfa_verified_at' => null])->save();
    expect(fn () => sisPiiReconcile($f))->toThrow(AuthorizationException::class);
});

it('rechecks actual targets even when the reconciliation receipt already exists', function (): void {
    $f = sisPiiFixture('pii-reconciliation-receipt-drift');
    sisPiiExecute($f);
    sisPiiReconcile($f, true);
    $receipts = DB::table('tenant_import_audit_receipts')->count();
    DB::table('guardians')->update(['phone_ciphertext' => Crypt::encryptString('changed-synthetic-phone')]);
    expect(fn () => sisPiiReconcile($f, true))->toThrow(ValidationException::class);
    expect(fn () => sisPiiExecute($f))->toThrow(ValidationException::class);
    expect(DB::table('tenant_import_reconciliation_runs')->count())->toBe(1)
        ->and(DB::table('tenant_import_audit_receipts')->count())->toBe($receipts);
});

it('rejects incomplete chunk evidence before recording a reconciliation receipt', function (): void {
    $f = sisPiiFixture('pii-reconciliation-missing-chunk');
    sisPiiExecute($f);
    DB::table('tenant_import_chunks')->where('batch_id', $f['batch'])->where('ordinal', 4)->delete();
    expect(fn () => sisPiiReconcile($f, true))->toThrow(ValidationException::class);
    expect(DB::table('tenant_import_reconciliation_runs')->count())->toBe(0)
        ->and(DB::table('tenant_import_batches')->where('id', $f['batch'])->value('status'))->toBe('running');
});

it('rejects relationship additions outside the sealed coverage', function (): void {
    $f = sisPiiFixture('pii-reconciliation-extra-relationship');
    sisPiiExecute($f);
    $student = DB::table('students')->first();
    $guardian = DB::table('guardians')->where('id', '!=', DB::table('student_guardians')->where('student_id', $student->id)->value('guardian_id'))->first();
    DB::table('student_guardians')->insert([
        'id' => (string) Str::uuid7(), 'tenant_id' => $f['runtime']['tenant_id'],
        'student_id' => $student->id, 'guardian_id' => $guardian->id, 'relationship' => 'synthetic-extra',
        'is_primary' => false, 'has_financial_responsibility' => false, 'can_pick_up' => false,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    expect(fn () => sisPiiReconcile($f, true))->toThrow(ValidationException::class);
    expect(DB::table('tenant_import_reconciliation_runs')->count())->toBe(0);
});

it('rejects changed ownership lineage and foreign-tenant target reconciliation', function (): void {
    $f = sisPiiFixture('pii-reconciliation-lineage');
    sisPiiExecute($f);
    $link = DB::table('legacy_record_links')->where('migration_batch_id', $f['batch'])->first();
    $metadata = json_decode($link->metadata, true, flags: JSON_THROW_ON_ERROR);
    $metadata['structure_batch_id'] = (string) Str::uuid7();
    DB::table('legacy_record_links')->where('id', $link->id)->update(['metadata' => json_encode($metadata, JSON_THROW_ON_ERROR)]);
    expect(fn () => sisPiiReconcile($f, true))->toThrow(ValidationException::class);
    activateTestTenantContext(runtimeTenantContext('pii-reconciliation-other-tenant'));
    expect(fn () => sisPiiReconcile($f, true))->toThrow(ValidationException::class);
    expect(DB::table('tenant_import_reconciliation_runs')->count())->toBe(0);
});

it('runs private target reconciliation dry-run first and requires both checksums to record', function (): void {
    $f = sisPiiFixture('pii-reconciliation-command');
    sisPiiExecute($f);
    $planPath = tempnam(sys_get_temp_dir(), 'sis-plan-');
    $bundlePath = tempnam(sys_get_temp_dir(), 'sis-bundle-');
    file_put_contents($planPath, json_encode($f['plan'], JSON_THROW_ON_ERROR));
    file_put_contents($bundlePath, json_encode($f['bundle'], JSON_THROW_ON_ERROR));
    chmod($bundlePath, 0600);
    $args = ['plan' => $planPath, 'bundle' => $bundlePath, 'structure_batch' => $f['structureBatch'], 'batch' => $f['batch'], 'actor' => $f['approver']->getKey()];
    try {
        $this->artisan('sis:reconcile-pii', $args)->expectsOutputToContain('no receipt was written')->assertExitCode(0);
        activateTestTenantContext($f['runtime']);
        expect(DB::table('tenant_import_reconciliation_runs')->count())->toBe(0);
        $this->artisan('sis:reconcile-pii', [...$args, '--record' => true])->assertExitCode(2);
        $this->artisan('sis:reconcile-pii', [...$args, '--record' => true,
            '--expected-plan-checksum' => $f['plan']['plan_checksum'], '--expected-bundle-checksum' => str_repeat('0', 64),
        ])->assertExitCode(2);
        $this->artisan('sis:reconcile-pii', [...$args, '--record' => true,
            '--expected-plan-checksum' => $f['plan']['plan_checksum'], '--expected-bundle-checksum' => $f['bundle']['bundle_checksum'],
        ])->expectsOutputToContain('reconciliation recorded')->assertExitCode(0);
        activateTestTenantContext($f['runtime']);
        expect(DB::table('tenant_import_reconciliation_runs')->count())->toBe(1);
        chmod($bundlePath, 0644);
        clearstatcache(true, $bundlePath);
        $this->artisan('sis:reconcile-pii', $args)->assertExitCode(2);
    } finally {
        unlink($planPath);
        unlink($bundlePath);
    }
});

it('preflights without writing and commits encrypted, separately approved PII with stable exact replay', function (): void {
    $f = sisPiiFixture('pii-exact-replay');
    $before = DB::table('audit_events')->count();
    // Canonical object checksums make JSON member order immaterial.
    $f['bundle']['target_context'] = array_reverse($f['bundle']['target_context'], true);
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
    $operations = app(GovernedImportOperations::class);
    $actorHash = $operations->stableActorHash($f['actor']);
    $original = DB::table('tenant_import_batch_approvals')->where('batch_id', $f['batch'])->first();
    DB::table('tenant_import_batch_approvals')->where('batch_id', $f['batch'])->update(['approved_actor_hash' => $actorHash]);
    expect(fn () => sisPiiExecute($f))->toThrow(ValidationException::class);
    DB::table('tenant_import_batch_approvals')->where('batch_id', $f['batch'])->update(['approved_actor_hash' => $original->approved_actor_hash, 'requested_actor_hash' => $original->approved_actor_hash]);
    expect(fn () => sisPiiExecute($f))->toThrow(ValidationException::class);
    DB::table('tenant_import_batch_approvals')->where('batch_id', $f['batch'])->update(['requested_actor_hash' => $original->requested_actor_hash]);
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
        expect(fn () => sisPiiExecute($f))->toThrow(QueryException::class);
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
        $this->artisan('sis:migrate-pii', [...$args, '--execute' => true,
            '--expected-plan-checksum' => $f['plan']['plan_checksum'],
            '--expected-bundle-checksum' => $f['bundle']['bundle_checksum'],
        ])->expectsOutputToContain('SIS PII batch committed')->assertExitCode(0);
        activateTestTenantContext($f['runtime']);
        expect(DB::table('students')->count())->toBe(2);
        chmod($bundlePath, 0644);
        clearstatcache(true, $bundlePath);
        $this->artisan('sis:migrate-pii', $args)->assertExitCode(2);
    } finally {
        unlink($planPath);
        unlink($bundlePath);
    }
});

it('keeps the approver excluded after email reverification or verification removal', function (): void {
    $f = sisPiiFixture('pii-stable-approver');
    $f['actor'] = $f['approver'];
    $f['actor']->forceFill(['email' => 'reverified-approver@example.test', 'email_verified_at' => now()->addHour()])->save();
    expect(fn () => sisPiiExecute($f))->toThrow(ValidationException::class);
    $f['actor']->forceFill(['email_verified_at' => null])->save();
    expect(fn () => sisPiiExecute($f, false))->toThrow(AuthorizationException::class);
    expect(DB::table('students')->count())->toBe(0);
});

it('requires stable identity evidence for legacy batch approval and PII execution', function (): void {
    $f = sisPiiFixture('pii-legacy-identity');
    DB::table('tenant_import_batches')->where('id', $f['batch'])->update(['requested_actor_hash' => null, 'status' => 'validated']);
    DB::table('tenant_import_batch_approvals')->where('batch_id', $f['batch'])->delete();
    $validation = DB::table('tenant_import_validation_runs')->where('batch_id', $f['batch'])->first();
    expect(fn () => app(GovernedImportOperations::class)->approveBatch($f['approver'], $f['batch'], [
        'validation_report_checksum' => $validation->report_checksum, 'approval_evidence_checksum' => $f['bundle']['bundle_checksum'],
    ]))->toThrow(ValidationException::class);
    expect(fn () => sisPiiExecute($f))->toThrow(ValidationException::class);
});

it('executes approved source references up to the compiler and sealer maximum', function (): void {
    $f = sisPiiFixture('pii-long-source-reference', true);
    expect(sisPiiExecute($f)['row_count'])->toBe(10);
    expect(DB::table('legacy_record_links')->where('migration_batch_id', $f['batch'])->whereRaw('char_length(source_id) = 128')->count())->toBe(4);
    expect(sisPiiExecute($f)['replayed'])->toBeTrue();
});

it('keeps a requester excluded from approval after email reverification', function (): void {
    $f = sisPiiFixture('pii-stable-requester');
    $operations = app(GovernedImportOperations::class);
    $f['actor']->forceFill(['platform_role' => 'platform_super_admin'])->save();
    $schema = hash('sha256', 'stable-requester-schema');
    $template = $operations->stageTemplate($f['actor'], [
        'template_key' => 'stable-requester-template', 'version' => 1, 'domain' => 'sis',
        'required_columns' => ['source_ref'], 'foreign_key_rules' => [], 'schema_signature' => $schema,
    ]);
    $approvedTemplateId = DB::table('tenant_import_batches')->where('id', $f['batch'])->value('template_id');
    $batch = $operations->createBatch($f['actor'], [
        'template_id' => $approvedTemplateId, 'batch_key' => 'stable-requester-batch', 'source_system' => 'smart_school_7_2',
        'source_fingerprint' => hash('sha256', 'stable-requester-artifact'), 'source_checksum' => $f['bundle']['bundle_checksum'],
        'mapping_checksum' => $f['plan']['plan_checksum'], 'source_row_count' => 10, 'chunk_size' => 3,
    ]);
    $validation = DB::table('tenant_import_validation_runs')->where('batch_id', $f['batch'])->first();
    $operations->recordValidation($f['actor'], $batch['data']->id, [
        'validation_key' => 'stable-requester-validation', 'valid_row_count' => 10, 'invalid_row_count' => 0,
        'duplicate_row_count' => 0, 'orphan_row_count' => 0, 'blocking_item_count' => 0,
        'schema_signature' => $validation->schema_signature, 'report_checksum' => $validation->report_checksum,
        'error_artifact_checksum' => null, 'validated_at' => now(),
    ]);
    $f['actor']->forceFill(['email' => 'reverified-requester@example.test', 'email_verified_at' => now()->addHour()])->save();
    expect(fn () => $operations->approveTemplate($f['actor'], $template['data']->id, hash('sha256', 'approval')))->toThrow(ValidationException::class);
    expect(fn () => $operations->approveBatch($f['actor'], $batch['data']->id, [
        'validation_report_checksum' => $validation->report_checksum, 'approval_evidence_checksum' => $f['bundle']['bundle_checksum'],
    ]))->toThrow(ValidationException::class);
});
