<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Sis\Models\Student;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('enforces the PostgreSQL tenant policy underneath the Eloquent scope', function (): void {
    if (DB::getDriverName() !== 'pgsql') {
        throw new RuntimeException('PostgreSQL RLS acceptance requires the pgsql test connection.');
    }

    $tenantA = academicSisContext();
    $tenantBId = (string) Str::uuid7();

    app(PostgresTenantScope::class)->activate($tenantA['tenant_id']);
    app(TenantContext::class)->initialize(
        tenantId: $tenantA['tenant_id'],
        institutionId: $tenantA['institution_id'],
        campusId: $tenantA['campus_id'],
    );

    $studentId = (string) Str::uuid7();
    DB::table('students')->insert([
        'id' => $studentId,
        'tenant_id' => $tenantA['tenant_id'],
        'institution_id' => $tenantA['institution_id'],
        'student_number' => 'RLS-A-001',
        'given_name' => 'Sanitized',
        'admitted_on' => '2026-08-01',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    app(TenantContext::class)->clear();
    app(TenantContext::class)->initialize(
        tenantId: $tenantBId,
    );
    app(PostgresTenantScope::class)->activate($tenantBId);

    expect(Student::query()->find($studentId))->toBeNull();
    expect(DB::table('students')->where('id', $studentId)->exists())->toBeFalse();
});
