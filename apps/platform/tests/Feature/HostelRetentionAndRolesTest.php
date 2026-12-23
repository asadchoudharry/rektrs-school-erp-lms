<?php

use App\Domain\Identity\Actions\ProvisionHostelRoleProfiles;
use App\Domain\Identity\Actions\UpsertTenantRole;
use App\Domain\Identity\Models\TenantRole;
use App\Domain\Operations\Models\HostelAllocation;
use App\Domain\Operations\Models\HostelRoom;
use App\Domain\Operations\Models\HostelVisitor;
use App\Domain\Sis\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/** @return array{runtime:array<string,mixed>,visitor:HostelVisitor} */
function expiredHostelVisitorFixture(string $label, bool $expired = true): array
{
    $runtime = runtimeTenantContext($label);
    $student = Student::query()->create([
        'institution_id' => $runtime['institution_id'],
        'student_number' => 'RETENTION-'.strtoupper(substr(md5($label), 0, 8)),
        'given_name' => 'Synthetic',
        'admitted_on' => now()->subYear()->toDateString(),
        'status' => 'active',
    ]);
    $room = HostelRoom::query()->create([
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'hostel_code' => 'RETENTION-HOSTEL',
        'room_code' => 'RETENTION-ROOM',
        'capacity' => 2,
        'resident_policy' => 'school',
        'status' => 'available',
    ]);
    $allocation = HostelAllocation::query()->create([
        'hostel_room_id' => $room->getKey(),
        'student_id' => $student->getKey(),
        'allocation_key' => 'retention-allocation-'.substr(md5($label), 0, 12),
        'bed_code' => 'RETENTION-BED',
        'guardian_evidence_hash' => hash('sha256', 'synthetic'),
        'check_in_at' => now()->subYear(),
        'status' => 'approved',
    ]);
    $visitor = HostelVisitor::query()->create([
        'hostel_allocation_id' => $allocation->getKey(),
        'visit_key' => 'retention-visitor-'.substr(md5($label), 0, 12),
        'visitor_name' => 'Synthetic Visitor',
        'contact_number' => '+15550101010',
        'purpose' => 'Retention test',
        'status' => 'checked_out',
        'expected_at' => now()->subDays(100),
        'checked_in_at' => now()->subDays(100),
        'checked_out_at' => now()->subDays(99),
        'retention_expires_at' => $expired ? now()->subDays(50) : now()->addDays(10),
        'recorded_by' => $runtime['actor']->getKey(),
        'request_checksum' => hash('sha256', $label),
    ]);

    DB::table('hostel_visitors')->where('id', $visitor->getKey())->update(['created_at' => now()->subDays(100)]);

    DB::table('tenant_data_retention_policies')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $runtime['tenant_id'],
        'version' => 1,
        'data_region' => 'us',
        'retention_rules' => json_encode(['operations' => 30], JSON_THROW_ON_ERROR),
        'status' => 'active',
        'requested_by_hash' => hash('sha256', 'requester'),
        'approved_by_hash' => hash('sha256', 'approver'),
        'policy_checksum' => hash('sha256', 'policy-'.$label),
        'approval_evidence_checksum' => hash('sha256', 'approval-'.$label),
        'effective_at' => now()->subDays(60),
        'approved_at' => now()->subDays(60),
        'created_at' => now()->subDays(60),
        'updated_at' => now()->subDays(60),
    ]);

    return ['runtime' => $runtime, 'visitor' => $visitor];
}

it('previews expired visitor deletion without mutating data and executes with an audit receipt', function (): void {
    $fixture = expiredHostelVisitorFixture('hostel-retention-purge');
    $tenantId = $fixture['runtime']['tenant_id'];
    $this->artisan('hostel:purge-expired-visitors', ['tenant' => $tenantId])
        ->assertSuccessful()
        ->expectsOutputToContain('hostel-visitor-purge|eligible=1|deleted=0|mode=preview');
    activateTestTenantContext($fixture['runtime']);
    expect(HostelVisitor::query()->whereKey($fixture['visitor']->getKey())->exists())->toBeTrue();

    $this->artisan('hostel:purge-expired-visitors', ['tenant' => $tenantId, '--execute' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('hostel-visitor-purge|eligible=1|deleted=1|mode=execute');
    activateTestTenantContext($fixture['runtime']);
    expect(HostelVisitor::query()->whereKey($fixture['visitor']->getKey())->exists())->toBeFalse()
        ->and(DB::table('audit_events')->where('action', 'operations.hostel.visitors.retention_purged')->count())->toBe(1);
});

it('retains records protected by active legal holds and fails closed without an approved operations rule', function (): void {
    $fixture = expiredHostelVisitorFixture('hostel-retention-hold');
    $tenantId = $fixture['runtime']['tenant_id'];
    DB::table('tenant_legal_holds')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $tenantId,
        'hold_key_hash' => hash('sha256', 'hostel-hold-key'),
        'scope_type' => 'record',
        'record_reference_hash' => hash('sha256', (string) $fixture['visitor']->getKey()),
        'reason_code' => 'LEGAL_REVIEW',
        'status' => 'active',
        'placed_by_hash' => hash('sha256', 'placer'),
        'evidence_checksum' => hash('sha256', 'hold-evidence'),
        'placed_at' => now()->subDay(),
        'created_at' => now()->subDay(),
        'updated_at' => now()->subDay(),
    ]);
    $this->artisan('hostel:purge-expired-visitors', ['tenant' => $tenantId, '--execute' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('eligible=0');
    activateTestTenantContext($fixture['runtime']);
    expect(HostelVisitor::query()->whereKey($fixture['visitor']->getKey())->exists())->toBeTrue();
});

it('provisions scoped hostel manager, warden and security roles idempotently without wildcard permissions', function (): void {
    $runtime = runtimeTenantContext('hostel-role-provisioning');
    $action = app(ProvisionHostelRoleProfiles::class);
    $first = $action->handle($runtime['actor']);
    $second = $action->handle($runtime['actor']);
    expect(array_keys($first))->toBe(['hostel_manager', 'hostel_warden', 'hostel_security_desk']);
    foreach ($first as $key => $result) {
        expect($result['created'])->toBeTrue()
            ->and($second[$key]['created'])->toBeFalse()
            ->and($result['role']->is_system)->toBeTrue()
            ->and($result['role']->permissions)->not->toContain('*');
    }
    expect($first['hostel_manager']['role']->permissions)->toContain('operations.hostel.fees.bill')
        ->and($first['hostel_warden']['role']->permissions)->not->toContain('operations.hostel.fees.bill')
        ->and($first['hostel_security_desk']['role']->permissions)->not->toContain('operations.hostel.fees.collect');
});

it('keeps provisioned system roles immutable through tenant role upsert', function (): void {
    $runtime = runtimeTenantContext('hostel-role-immutable');
    $roles = app(ProvisionHostelRoleProfiles::class)->handle($runtime['actor']);
    $role = $roles['hostel_warden']['role'];
    expect(fn () => app(UpsertTenantRole::class)->handle($runtime['actor'], [
        'role_key' => 'hostel_warden',
        'name' => 'Escalated Warden',
        'permissions' => ['*'],
        'expected_version' => 1,
    ]))->toThrow(ValidationException::class);
    activateTestTenantContext($runtime);
    expect(TenantRole::query()->where('role_key', 'hostel_warden')->value('name'))->toBe('Hostel Warden');
});

it('does not purge an unexpired visitor even with an old creation date', function (): void {
    $fixture = expiredHostelVisitorFixture('hostel-retention-future', false);
    $this->artisan('hostel:purge-expired-visitors', ['tenant' => $fixture['runtime']['tenant_id'], '--execute' => true])
        ->expectsOutputToContain('eligible=0')
        ->assertSuccessful();
    activateTestTenantContext($fixture['runtime']);
    expect(HostelVisitor::query()->whereKey($fixture['visitor']->getKey())->exists())->toBeTrue();
});

it('protects an expired visitor still checked in and fails closed without an approved policy', function (): void {
    $fixture = expiredHostelVisitorFixture('hostel-retention-active');
    $runtime = $fixture['runtime'];
    DB::table('hostel_visitors')->where('id', $fixture['visitor']->getKey())->update(['status' => 'checked_in', 'checked_out_at' => null]);
    $this->artisan('hostel:purge-expired-visitors', ['tenant' => $runtime['tenant_id'], '--execute' => true])
        ->expectsOutputToContain('eligible=0')
        ->assertSuccessful();
    activateTestTenantContext($runtime);
    expect(HostelVisitor::query()->whereKey($fixture['visitor']->getKey())->exists())->toBeTrue();

    DB::table('tenant_data_retention_policies')->where('tenant_id', $runtime['tenant_id'])->delete();
    $this->artisan('hostel:purge-expired-visitors', ['tenant' => $runtime['tenant_id'], '--execute' => true])
        ->expectsOutputToContain('No effective approved tenant retention policy exists')
        ->assertFailed();
    activateTestTenantContext($runtime);
    expect(HostelVisitor::query()->whereKey($fixture['visitor']->getKey())->exists())->toBeTrue();
});

it('fails closed when an active retention policy lacks independent approval evidence', function (): void {
    $fixture = expiredHostelVisitorFixture('hostel-retention-unapproved');
    $runtime = $fixture['runtime'];
    DB::table('tenant_data_retention_policies')->where('tenant_id', $runtime['tenant_id'])->update([
        'approved_by_hash' => null,
        'approval_evidence_checksum' => null,
        'approved_at' => null,
    ]);

    $this->artisan('hostel:purge-expired-visitors', ['tenant' => $runtime['tenant_id'], '--execute' => true])
        ->expectsOutputToContain('No effective approved tenant retention policy exists')
        ->assertFailed();

    activateTestTenantContext($runtime);
    expect(HostelVisitor::query()->whereKey($fixture['visitor']->getKey())->exists())->toBeTrue();
});
