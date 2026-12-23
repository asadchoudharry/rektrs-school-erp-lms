<?php

use App\Domain\Operations\Models\HostelAllocation;
use App\Domain\Operations\Models\HostelRoom;
use App\Domain\Sis\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/** @param array<string, mixed> $runtime */
function hostelVisitorAllocation(array $runtime): HostelAllocation
{
    $student = Student::query()->create([
        'institution_id' => $runtime['institution_id'],
        'student_number' => 'HOSTEL-VISITOR-001',
        'given_name' => 'Synthetic',
        'admitted_on' => '2026-01-01',
        'status' => 'active',
    ]);
    $room = HostelRoom::query()->create([
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'hostel_code' => 'H1',
        'room_code' => 'R1',
        'capacity' => 2,
        'resident_policy' => 'school',
        'status' => 'available',
    ]);

    return HostelAllocation::query()->create([
        'hostel_room_id' => $room->getKey(),
        'student_id' => $student->getKey(),
        'allocation_key' => 'hostel-visitor-allocation-001',
        'bed_code' => 'B1',
        'guardian_evidence_hash' => hash('sha256', 'synthetic'),
        'check_in_at' => now()->subDay(),
        'status' => 'approved',
    ]);
}

/** @return array<string, mixed> */
function hostelVisitorInput(HostelAllocation $allocation): array
{
    return [
        'hostel_allocation_id' => $allocation->getKey(),
        'visit_key' => 'hostel-visitor-test-001',
        'visitor_name' => 'Synthetic Visitor',
        'contact_number' => '+15550123456',
        'purpose' => 'Family visit',
        'expected_at' => now()->toIso8601String(),
        'retention_expires_at' => now()->addDay()->toIso8601String(),
    ];
}

it('P3-T08 T10 T12 registers an active resident visitor and governs lifecycle replay', function (): void {
    $runtime = runtimeTenantContext('hostel-visitor-lifecycle');
    $allocation = hostelVisitorAllocation($runtime);
    $input = hostelVisitorInput($allocation);
    $url = '/api/v1/operations/hostel/visitors';
    $id = $this->postJson($url, $input, $runtime['headers'])->assertCreated()->json('data.id');
    $this->postJson($url, $input, $runtime['headers'])->assertOk()->assertJsonPath('meta.replayed', true);
    $this->postJson($url, [...$input, 'purpose' => 'Different'], $runtime['headers'])->assertUnprocessable();
    $this->getJson($url.'?per_page=1', $runtime['headers'])->assertOk()->assertJsonPath('total', 1)->assertJsonMissingPath('data.0.visitor_name');
    $this->getJson($url.'/'.$id, $runtime['headers'])->assertOk()->assertJsonPath('data.visitor_name', 'Synthetic Visitor');
    $transition = ['to_status' => 'checked_in', 'evidence_checksum' => hash('sha256', 'entry')];
    $this->postJson($url.'/'.$id.'/transitions', [...$transition, 'to_status' => 'checked_out'], $runtime['headers'])->assertUnprocessable();
    $this->postJson($url.'/'.$id.'/transitions', $transition, $runtime['headers'])->assertOk()->assertJsonPath('data.status', 'checked_in');
    $this->postJson($url.'/'.$id.'/transitions', $transition, $runtime['headers'])->assertOk();
    $this->postJson($url.'/'.$id.'/transitions', [...$transition, 'evidence_checksum' => hash('sha256', 'changed')], $runtime['headers'])->assertUnprocessable();
    $this->postJson($url.'/'.$id.'/transitions', [...$transition, 'to_status' => 'checked_out'], $runtime['headers'])->assertOk()->assertJsonPath('data.status', 'checked_out');
    activateTestTenantContext($runtime);
    expect(DB::table('audit_events')->where('aggregate_id', $id)->count())->toBe(3);
    expect(DB::table('hostel_visitors')->where('id', $id)->value('visitor_name'))->not->toBe('Synthetic Visitor');
});

it('P3-T09 rejects inactive resident allocations', function (): void {
    $runtime = runtimeTenantContext('hostel-visitor-inactive');
    $allocation = hostelVisitorAllocation($runtime);
    $allocation->update(['check_out_at' => now()]);
    $this->postJson('/api/v1/operations/hostel/visitors', hostelVisitorInput($allocation), $runtime['headers'])->assertUnprocessable();
});

it('P3-T11 rejects cross tenant visitor reads and registration and enforces raw RLS', function (): void {
    $first = runtimeTenantContext('hostel-visitor-first');
    $allocation = hostelVisitorAllocation($first);
    $input = hostelVisitorInput($allocation);
    $url = '/api/v1/operations/hostel/visitors';
    $id = $this->postJson($url, $input, $first['headers'])->assertCreated()->json('data.id');
    $second = runtimeTenantContext('hostel-visitor-second');
    $this->getJson($url.'/'.$id, $second['headers'])->assertNotFound();
    $this->postJson($url, $input, $second['headers'])->assertNotFound();
    activateTestTenantContext($second);
    expect(DB::table('hostel_visitors')->where('id', $id)->exists())->toBeFalse();
});

it('denies hostel visitor access without explicit permissions', function (): void {
    $runtime = runtimeTenantContext('hostel-visitor-denied');
    $allocation = hostelVisitorAllocation($runtime);
    DB::table('tenant_memberships')->where('user_id', $runtime['actor']->getKey())->update(['permissions' => json_encode(['operations.hostel.read'], JSON_THROW_ON_ERROR)]);
    $url = '/api/v1/operations/hostel/visitors';
    $this->getJson($url, $runtime['headers'])->assertForbidden();
    $this->postJson($url, hostelVisitorInput($allocation), $runtime['headers'])->assertForbidden();
});
