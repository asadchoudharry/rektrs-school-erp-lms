<?php

use App\Domain\Sis\Actions\RecordSisMigrationRehearsal;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/** @return array<string, mixed> */
function sisMigrationReport(string $fingerprintSeed): array
{
    return [
        'source_name' => 'sanitized-smart-school-snapshot',
        'source_fingerprint' => hash('sha256', $fingerprintSeed),
        'sanitized_at' => '2026-09-13T05:00:00+00:00',
        'contains_direct_identifiers' => false,
        'expected_counts' => ['students' => 120, 'guardians' => 98],
        'observed_counts' => ['students' => 120, 'guardians' => 98],
        'checks' => [
            [
                'name' => 'student-count',
                'status' => 'passed',
                'source_count' => 120,
                'target_count' => 120,
                'difference' => 0,
                'details' => ['scope' => 'tenant'],
            ],
            [
                'name' => 'guardian-count',
                'status' => 'passed',
                'source_count' => 98,
                'target_count' => 98,
                'difference' => 0,
                'details' => ['scope' => 'tenant'],
            ],
        ],
        'review_items' => [],
    ];
}

it('binds one source fingerprint to the exact sanitized rehearsal report and actor', function (): void {
    $runtime = runtimeTenantContext('sis-migration-replay');
    $action = app(RecordSisMigrationRehearsal::class);
    $report = sisMigrationReport('sis-migration-replay-source');

    $first = $action->handle($runtime['actor'], $report);
    $replay = $action->handle($runtime['actor'], [
        ...$report,
        'expected_counts' => ['guardians' => 98, 'students' => 120],
        'observed_counts' => ['guardians' => 98, 'students' => 120],
    ]);

    expect($first['replayed'])->toBeFalse()
        ->and($replay['replayed'])->toBeTrue()
        ->and($replay['batch_id'])->toBe($first['batch_id'])
        ->and(DB::table('sis_migration_batches')->count())->toBe(1)
        ->and(DB::table('sis_reconciliation_checks')->count())->toBe(2)
        ->and(DB::table('audit_events')->where('action', 'sis.migration.rehearsal.recorded')->count())->toBe(1);

    expect(fn () => $action->handle($runtime['actor'], [
        ...$report,
        'observed_counts' => ['students' => 119, 'guardians' => 98],
    ]))->toThrow(
        ValidationException::class,
        'does not match the original report evidence or actor',
    );

    expect(DB::table('sis_migration_batches')->count())->toBe(1)
        ->and(DB::table('sis_reconciliation_checks')->count())->toBe(2)
        ->and(DB::table('audit_events')->where('action', 'sis.migration.rehearsal.recorded')->count())->toBe(1);
});

it('fails closed on unverifiable legacy replay and preserves tenant isolation', function (): void {
    $tenantA = runtimeTenantContext('sis-migration-legacy-a');
    $report = sisMigrationReport('sis-migration-legacy-source');
    $batchId = (string) Str::uuid7();

    DB::table('sis_migration_batches')->insert([
        'id' => $batchId,
        'tenant_id' => $tenantA['tenant_id'],
        'source_name' => $report['source_name'],
        'source_fingerprint' => $report['source_fingerprint'],
        'sanitized_at' => $report['sanitized_at'],
        'status' => 'review',
        'expected_counts' => json_encode($report['expected_counts'], JSON_THROW_ON_ERROR),
        'observed_counts' => json_encode($report['observed_counts'], JSON_THROW_ON_ERROR),
        'review_count' => 0,
        'initiated_by' => $tenantA['actor']->getKey(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => app(RecordSisMigrationRehearsal::class)->handle($tenantA['actor'], $report))
        ->toThrow(ValidationException::class, 'does not match the original report evidence or actor');

    $fresh = sisMigrationReport('sis-migration-tenant-a-visible');
    app(RecordSisMigrationRehearsal::class)->handle($tenantA['actor'], $fresh);
    expect(DB::table('sis_migration_batches')->count())->toBe(2);

    $tenantB = runtimeTenantContext('sis-migration-legacy-b');
    activateTestTenantContext($tenantB);

    expect(DB::table('sis_migration_batches')->count())->toBe(0)
        ->and(DB::table('sis_reconciliation_checks')->count())->toBe(0)
        ->and(DB::table('sis_migration_review_items')->count())->toBe(0);

    app(PostgresTenantScope::class)->clear();
});
