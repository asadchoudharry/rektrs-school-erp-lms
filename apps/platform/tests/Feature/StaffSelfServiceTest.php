<?php

use App\Domain\Operations\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function staffSelfContext(string $label): array
{
    $c = runtimeTenantContext($label);
    DB::table('tenant_memberships')->where('tenant_id', $c['tenant_id'])->where('user_id', $c['actor']->getKey())->update(['role_key' => 'staff']);

    $e = Employee::query()->create([
        'institution_id' => $c['institution_id'], 'campus_id' => $c['campus_id'], 'user_id' => $c['actor']->getKey(),
        'employee_number' => 'EMP-'.strtoupper(substr(hash('sha1', $label), 0, 8)), 'display_name' => 'Synthetic Staff',
        'department_code' => 'OPS', 'designation_code' => 'OFFICER', 'employment_type' => 'permanent', 'status' => 'active', 'joined_on' => '2026-08-01',
    ]);
    Sanctum::actingAs($c['actor'], ["tenant:{$c['tenant_id']}", 'tenant:access']);

    return [...$c, 'employee' => $e];
}

it('returns the authenticated employee records and approved payslips only', function (): void {
    $c = staffSelfContext('staff-self-approved');
    $m = DB::table('tenant_memberships')->where('tenant_id', $c['tenant_id'])->where('user_id', $c['actor']->getKey())->where('status', 'active')->value('id');
    $reg = (string) Str::uuid7();
    DB::table('staff_attendance_registers')->insert(['id' => $reg, 'tenant_id' => $c['tenant_id'], 'institution_id' => $c['institution_id'], 'campus_id' => $c['campus_id'], 'attendance_on' => '2026-09-01', 'scope' => 'daily', 'status' => 'submitted', 'present_count' => 1, 'submitted_by' => $c['actor']->getKey(), 'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('staff_attendance_entries')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $c['tenant_id'], 'staff_attendance_register_id' => $reg, 'tenant_membership_id' => $m, 'status' => 'present', 'source' => 'manual', 'late_minutes' => 0, 'recorded_at' => now(), 'recorded_by' => $c['actor']->getKey(), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('employee_leave_requests')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $c['tenant_id'], 'employee_id' => $c['employee']->getKey(), 'leave_key' => 'staff-self-leave-0001', 'leave_type' => 'annual', 'starts_on' => '2026-09-10', 'ends_on' => '2026-09-11', 'requested_minutes' => 960, 'balance_snapshot_minutes' => 4800, 'evidence_checksum' => hash('sha256', 'leave'), 'status' => 'approved', 'requested_by' => $c['actor']->getKey(), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('employee_benefit_enrollments')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $c['tenant_id'], 'employee_id' => $c['employee']->getKey(), 'enrollment_key' => 'staff-self-benefit-0001', 'benefit_code' => 'MEDICAL', 'provider_reference_hash' => hash('sha256', 'provider'), 'starts_on' => '2026-08-01', 'employer_minor' => 10000, 'employee_minor' => 2500, 'currency' => 'PKR', 'evidence_checksum' => hash('sha256', 'benefit'), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
    $period = (string) Str::uuid7();
    DB::table('payroll_periods')->insert(['id' => $period, 'tenant_id' => $c['tenant_id'], 'institution_id' => $c['institution_id'], 'period_key' => '2026-08', 'starts_on' => '2026-08-01', 'ends_on' => '2026-08-31', 'currency' => 'PKR', 'status' => 'closed', 'created_at' => now(), 'updated_at' => now()]);
    $run = (string) Str::uuid7();
    DB::table('payroll_runs')->insert(['id' => $run, 'tenant_id' => $c['tenant_id'], 'institution_id' => $c['institution_id'], 'campus_id' => $c['campus_id'], 'payroll_period_id' => $period, 'run_key' => 'staff-self-run-0001', 'status' => 'approved', 'gross_minor' => 100000, 'deduction_minor' => 10000, 'net_minor' => 90000, 'employee_count' => 1, 'input_checksum' => hash('sha256', 'input'), 'control_checksum' => hash('sha256', 'control'), 'approved_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('payroll_entries')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $c['tenant_id'], 'payroll_run_id' => $run, 'employee_id' => $c['employee']->getKey(), 'gross_minor' => 100000, 'deduction_minor' => 10000, 'net_minor' => 90000, 'earning_lines' => '[]', 'deduction_lines' => '[]', 'calculation_checksum' => hash('sha256', 'calc'), 'created_at' => now(), 'updated_at' => now()]);
    $this->getJson('/api/v1/operations/me', $c['headers'])->assertOk()->assertJsonPath('data.type', 'staff_self_service')
        ->assertJsonPath('data.attributes.profile.employee_number', $c['employee']->employee_number)
        ->assertJsonCount(1, 'data.attributes.attendance')->assertJsonCount(1, 'data.attributes.leave_requests')
        ->assertJsonCount(1, 'data.attributes.benefits')->assertJsonCount(1, 'data.attributes.payslips')
        ->assertJsonPath('data.attributes.payslips.0.net_minor', 90000);
});

it('returns not found when the authenticated account has no linked active employee', function (): void {
    $c = runtimeTenantContext('staff-self-unlinked');
    DB::table('tenant_memberships')->where('tenant_id', $c['tenant_id'])->where('user_id', $c['actor']->getKey())->update(['role_key' => 'staff']);
    Sanctum::actingAs($c['actor'], ["tenant:{$c['tenant_id']}", 'tenant:access']);
    $this->getJson('/api/v1/operations/me', $c['headers'])->assertNotFound();
});

it('never exposes prepared payroll runs as payslips', function (): void {
    $c = staffSelfContext('staff-self-prepared');
    $period = (string) Str::uuid7();
    DB::table('payroll_periods')->insert(['id' => $period, 'tenant_id' => $c['tenant_id'], 'institution_id' => $c['institution_id'], 'period_key' => '2026-09', 'starts_on' => '2026-09-01', 'ends_on' => '2026-09-30', 'currency' => 'PKR', 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
    $run = (string) Str::uuid7();
    DB::table('payroll_runs')->insert(['id' => $run, 'tenant_id' => $c['tenant_id'], 'institution_id' => $c['institution_id'], 'campus_id' => $c['campus_id'], 'payroll_period_id' => $period, 'run_key' => 'staff-self-prepared-0001', 'status' => 'prepared', 'gross_minor' => 100000, 'deduction_minor' => 10000, 'net_minor' => 90000, 'employee_count' => 1, 'input_checksum' => hash('sha256', 'input'), 'control_checksum' => hash('sha256', 'control'), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('payroll_entries')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $c['tenant_id'], 'payroll_run_id' => $run, 'employee_id' => $c['employee']->getKey(), 'gross_minor' => 100000, 'deduction_minor' => 10000, 'net_minor' => 90000, 'earning_lines' => '[]', 'deduction_lines' => '[]', 'calculation_checksum' => hash('sha256', 'calc'), 'created_at' => now(), 'updated_at' => now()]);
    $this->getJson('/api/v1/operations/me', $c['headers'])->assertOk()->assertJsonCount(0, 'data.attributes.payslips');
});

it('denies an employee linked to a non-staff membership', function (): void {
    $c = staffSelfContext('staff-self-wrong-role');
    DB::table('tenant_memberships')->where('tenant_id', $c['tenant_id'])->where('user_id', $c['actor']->getKey())->update(['role_key' => 'institution_admin']);

    $this->getJson('/api/v1/operations/me', $c['headers'])->assertForbidden();
});

it('requires authentication', function (): void {
    $this->getJson('/api/v1/operations/me')->assertUnauthorized();
});

it('does not disclose another staff user profile', function (): void {
    $c = staffSelfContext('staff-self-other-user');
    $other = User::query()->create([
        'name' => 'Other Synthetic Staff',
        'email' => 'other-staff-self@example.test',
        'password' => 'not-used-in-test',
        'platform_role' => null,
        'email_verified_at' => now(),
    ]);
    DB::table('tenant_memberships')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $c['tenant_id'],
        'user_id' => $other->getKey(),
        'role_key' => 'staff',
        'permissions' => json_encode([], JSON_THROW_ON_ERROR),
        'status' => 'active',
        'accepted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    Sanctum::actingAs($other, ["tenant:{$c['tenant_id']}", 'tenant:access']);

    $this->getJson('/api/v1/operations/me', $c['headers'])->assertNotFound();
});

it('denies a different tenant context', function (): void {
    $c = staffSelfContext('staff-self-tenant-a');
    $other = runtimeTenantContext('staff-self-tenant-b');
    Sanctum::actingAs($c['actor'], ["tenant:{$c['tenant_id']}", 'tenant:access']);

    $this->getJson('/api/v1/operations/me', $other['headers'])->assertForbidden();
});
