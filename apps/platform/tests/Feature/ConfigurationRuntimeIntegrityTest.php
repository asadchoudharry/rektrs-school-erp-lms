<?php

use App\Domain\Configuration\GovernedConfigurationOperations;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function configurationActor(array $context, string $role): User
{
    $actor = User::query()->create([
        'name' => ucfirst(str_replace('_', ' ', $role)),
        'email' => $role.'-'.Str::lower(Str::random(8)).'@example.test',
        'password' => 'not-used-in-test',
        'platform_role' => $role,
        'status' => 'active',
        'email_verified_at' => now(),
        'platform_mfa_verified_at' => now(),
    ]);

    activateTestTenantContext($context);

    return $actor;
}

it('replays an exact staged configuration version after monotonic state has advanced', function (): void {
    $context = runtimeTenantContext('configuration-stage-replay');
    $actor = configurationActor($context, 'platform_super_admin');
    $operations = app(GovernedConfigurationOperations::class);

    $schemaChecksum = hash('sha256', 'configuration-schema-v1');
    $set = $operations->createSet($actor, [
        'set_key' => 'configuration-stage-replay-set',
        'domain_code' => 'fees',
        'scope_type' => 'tenant',
        'scope_id' => null,
        'schema_version' => '1.0.0',
        'schema_checksum' => $schemaChecksum,
    ]);

    $input = [
        'version' => 1,
        'configuration' => ['currency' => 'PKR', 'grace_days' => 5],
        'configuration_checksum' => hash('sha256', 'configuration-stage-v1'),
        'schema_checksum' => $schemaChecksum,
        'effective_from' => null,
        'effective_until' => null,
    ];

    $first = $operations->stageVersion($actor, (string) $set['data']->id, $input);
    $replay = $operations->stageVersion($actor, (string) $set['data']->id, $input);

    expect($first['replayed'])->toBeFalse()
        ->and($replay['replayed'])->toBeTrue()
        ->and((string) $replay['data']->id)->toBe((string) $first['data']->id)
        ->and(DB::table('tenant_configuration_versions')->count())->toBe(1);
});

it('rejects conflicting configuration version checksum reuse across sets or payloads', function (): void {
    $context = runtimeTenantContext('configuration-stage-conflict');
    $actor = configurationActor($context, 'platform_super_admin');
    $operations = app(GovernedConfigurationOperations::class);
    $schemaChecksum = hash('sha256', 'configuration-schema-shared');

    $setA = $operations->createSet($actor, [
        'set_key' => 'configuration-conflict-set-a',
        'domain_code' => 'fees',
        'scope_type' => 'tenant',
        'scope_id' => null,
        'schema_version' => '1.0.0',
        'schema_checksum' => $schemaChecksum,
    ]);
    $setB = $operations->createSet($actor, [
        'set_key' => 'configuration-conflict-set-b',
        'domain_code' => 'attendance',
        'scope_type' => 'tenant',
        'scope_id' => null,
        'schema_version' => '1.0.0',
        'schema_checksum' => $schemaChecksum,
    ]);

    $checksum = hash('sha256', 'configuration-shared-checksum');
    $operations->stageVersion($actor, (string) $setA['data']->id, [
        'version' => 1,
        'configuration' => ['currency' => 'PKR'],
        'configuration_checksum' => $checksum,
        'schema_checksum' => $schemaChecksum,
        'effective_from' => null,
        'effective_until' => null,
    ]);

    expect(fn () => $operations->stageVersion($actor, (string) $setB['data']->id, [
        'version' => 1,
        'configuration' => ['currency' => 'SAR'],
        'configuration_checksum' => $checksum,
        'schema_checksum' => $schemaChecksum,
        'effective_from' => null,
        'effective_until' => null,
    ]))->toThrow(ValidationException::class);
});

it('preserves maker-checker approval and allows exact approval replay only by the same approver', function (): void {
    $context = runtimeTenantContext('configuration-approval');
    $maker = configurationActor($context, 'platform_super_admin');
    $operations = app(GovernedConfigurationOperations::class);
    $schemaChecksum = hash('sha256', 'configuration-approval-schema');

    $set = $operations->createSet($maker, [
        'set_key' => 'configuration-approval-set',
        'domain_code' => 'fees',
        'scope_type' => 'tenant',
        'scope_id' => null,
        'schema_version' => '1.0.0',
        'schema_checksum' => $schemaChecksum,
    ]);
    $version = $operations->stageVersion($maker, (string) $set['data']->id, [
        'version' => 1,
        'configuration' => ['late_fee_enabled' => false],
        'configuration_checksum' => hash('sha256', 'configuration-approval-v1'),
        'schema_checksum' => $schemaChecksum,
        'effective_from' => null,
        'effective_until' => null,
    ]);
    $impactChecksum = hash('sha256', 'configuration-impact');
    $operations->previewImpact($maker, (string) $version['data']->id, [
        'configuration_checksum' => hash('sha256', 'configuration-approval-v1'),
        'impact_checksum' => $impactChecksum,
        'affected_record_count' => 0,
        'blocking_item_count' => 0,
    ]);

    expect(fn () => $operations->approveVersion($maker, (string) $version['data']->id, [
        'impact_checksum' => $impactChecksum,
        'approval_evidence_checksum' => hash('sha256', 'maker-approval-attempt'),
    ]))->toThrow(ValidationException::class);

    $approver = configurationActor($context, 'institution_owner');
    $approvalEvidence = hash('sha256', 'configuration-approval-evidence');
    $approved = $operations->approveVersion($approver, (string) $version['data']->id, [
        'impact_checksum' => $impactChecksum,
        'approval_evidence_checksum' => $approvalEvidence,
    ]);
    $replay = $operations->approveVersion($approver, (string) $version['data']->id, [
        'impact_checksum' => $impactChecksum,
        'approval_evidence_checksum' => $approvalEvidence,
    ]);

    expect($approved->status)->toBe('approved')
        ->and($replay->status)->toBe('approved');
});

it('allocates one number per key and rejects conflicting allocation replay evidence', function (): void {
    $context = runtimeTenantContext('configuration-numbering');
    $actor = configurationActor($context, 'platform_super_admin');
    $tenantId = (string) $context['tenant_id'];
    $sequenceId = (string) Str::uuid7();

    activateTestTenantContext($context);
    DB::table('tenant_number_sequences')->insert([
        'id' => $sequenceId,
        'tenant_id' => $tenantId,
        'sequence_key_hash' => hash('sha256', $tenantId.'|student-number-sequence'),
        'sequence_code' => 'STUDENT_ADMISSION',
        'scope_type' => 'tenant',
        'scope_id' => null,
        'reset_policy' => 'annual',
        'format_pattern' => 'ADM-{period}-{number}',
        'next_value' => 100,
        'padding_width' => 6,
        'version' => 1,
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $operations = app(GovernedConfigurationOperations::class);
    $aggregateId = (string) Str::uuid7();
    $input = [
        'allocation_key' => 'student-admission-allocation-001',
        'aggregate_id' => $aggregateId,
        'period_key' => '2026-27',
        'expected_version' => 1,
        'allocation_checksum' => hash('sha256', 'allocation-001'),
        'allocated_at' => now()->toIso8601String(),
    ];

    $first = $operations->allocateNumber($actor, $sequenceId, $input);
    $replay = $operations->allocateNumber($actor, $sequenceId, $input);

    expect($first['replayed'])->toBeFalse()
        ->and($replay['replayed'])->toBeTrue()
        ->and($replay['data']->rendered_number)->toBe('ADM-2026-27-000100')
        ->and((int) DB::table('tenant_number_sequences')->where('id', $sequenceId)->value('next_value'))->toBe(101);

    expect(fn () => $operations->allocateNumber($actor, $sequenceId, [
        ...$input,
        'period_key' => '2027-28',
    ]))->toThrow(ValidationException::class);
});

it('keeps configuration rows invisible when the postgres tenant scope changes', function (): void {
    $tenantA = runtimeTenantContext('configuration-rls-a');
    $actorA = configurationActor($tenantA, 'platform_super_admin');
    $operations = app(GovernedConfigurationOperations::class);
    $schemaChecksum = hash('sha256', 'configuration-rls-schema');

    $operations->createSet($actorA, [
        'set_key' => 'configuration-rls-set-a',
        'domain_code' => 'fees',
        'scope_type' => 'tenant',
        'scope_id' => null,
        'schema_version' => '1.0.0',
        'schema_checksum' => $schemaChecksum,
    ]);

    $tenantB = runtimeTenantContext('configuration-rls-b');
    activateTestTenantContext($tenantB);

    expect(DB::table('tenant_configuration_sets')->count())->toBe(0);

    app(PostgresTenantScope::class)->clear();
});
