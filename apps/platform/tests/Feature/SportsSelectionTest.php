<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('exposes only active scoped employee selection to sports creators without HR authority', function (): void {
    $a = runtimeTenantContext('sports-selection');
    $employee = (string) Str::uuid7();
    activateTestTenantContext($a);
    DB::table('employees')->insert([
        'id' => $employee,
        'tenant_id' => $a['tenant_id'],
        'institution_id' => $a['institution_id'],
        'campus_id' => $a['campus_id'],
        'employee_number' => 'SPORT-SELECT-001',
        'display_name' => 'Synthetic Coach',
        'department_code' => 'SPORTS',
        'designation_code' => 'COACH',
        'employment_type' => 'full_time',
        'status' => 'active',
        'joined_on' => '2026-08-01',
        'metadata' => json_encode([], JSON_THROW_ON_ERROR),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('tenant_memberships')->where('user_id', $a['actor']->getKey())->update(['permissions' => json_encode(['sports.registers.read', 'sports.registers.create'], JSON_THROW_ON_ERROR)]);
    $this->getJson('/api/v1/sports/selection/employees?q=Synthetic', $a['headers'])->assertOk()
        ->assertExactJson(['data' => [['id' => $employee, 'display_name' => 'Synthetic Coach', 'role' => 'COACH']], 'meta' => ['page' => 1, 'per_page' => 25, 'total' => 1]]);
    $this->getJson('/api/v1/sports/selection/students', $a['headers'])->assertOk()->assertJsonPath('meta.total', 0);
    $b = runtimeTenantContext('sports-selection-other');
    $this->getJson('/api/v1/sports/selection/employees', $b['headers'])->assertOk()->assertJsonPath('meta.total', 0);
    activateTestTenantContext($b);
    DB::table('tenant_memberships')->where('user_id', $b['actor']->getKey())->update(['permissions' => json_encode(['sports.registers.read'], JSON_THROW_ON_ERROR)]);
    $this->getJson('/api/v1/sports/selection/students', $b['headers'])->assertForbidden();
    $this->getJson('/api/v1/sports/selection/employees', $b['headers'])->assertForbidden();
});
