<?php

use App\Domain\AcademicOperations\Actions\SubmitStaffAttendanceRegister;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('returns only personal teacher attendance counts while retaining administrator totals', function (): void {
    $runtime = academicOperationsRuntimeContext('teacher-staff-privacy');
    $teacher = User::query()->create([
        'name' => 'Synthetic Teacher', 'email' => 'teacher-privacy@example.test',
        'password' => 'not-used-in-test', 'status' => 'active', 'email_verified_at' => now(),
    ]);
    $teacherMembership = (string) Str::uuid7();
    DB::table('tenant_memberships')->insert([
        'id' => $teacherMembership, 'tenant_id' => $runtime['tenant_id'], 'user_id' => $teacher->getKey(),
        'role_key' => 'teacher', 'permissions' => json_encode(['attendance.registers.read'], JSON_THROW_ON_ERROR),
        'status' => 'active', 'accepted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $adminMembership = DB::table('tenant_memberships')->where('user_id', $runtime['actor']->getKey())->value('id');
    $action = app(SubmitStaffAttendanceRegister::class);
    $action->handle($runtime['actor'], [
        'attendance_on' => '2026-09-13',
        'entries' => [
            ['tenant_membership_id' => $teacherMembership, 'status' => 'remote'],
            ['tenant_membership_id' => $adminMembership, 'status' => 'absent'],
        ],
    ], 'teacher-staff-privacy-register-0001');
    $headers = [...$runtime['headers'], 'X-Academic-Session-ID' => $runtime['academic_session_id']];
    $url = '/api/v1/academic-operations/attendance?date=2026-09-13';

    $this->getJson($url, $headers)->assertOk()
        ->assertJsonPath('data.attributes.staff_register.counts.present', 1)
        ->assertJsonPath('data.attributes.staff_register.counts.absent', 1)
        ->assertJsonCount(2, 'data.attributes.staff_register.entries');

    Sanctum::actingAs($teacher, ["tenant:{$runtime['tenant_id']}", 'tenant:access']);
    $this->getJson($url, $headers)->assertOk()
        ->assertJsonPath('data.attributes.role_scope', 'teacher')
        ->assertJsonPath('data.attributes.staff_register.counts.present', 1)
        ->assertJsonPath('data.attributes.staff_register.counts.absent', 0)
        ->assertJsonPath('data.attributes.staff_register.counts.late', 0)
        ->assertJsonPath('data.attributes.staff_register.counts.leave', 0)
        ->assertJsonCount(1, 'data.attributes.staff_register.entries')
        ->assertJsonPath('data.attributes.staff_register.entries.0.tenant_membership_id', $teacherMembership);
});

it('does not disclose existence or totals of a staff register without a personal entry', function (): void {
    $runtime = academicOperationsRuntimeContext('teacher-staff-no-entry');
    $teacher = User::query()->create([
        'name' => 'Synthetic Teacher', 'email' => 'teacher-no-entry@example.test',
        'password' => 'not-used-in-test', 'status' => 'active', 'email_verified_at' => now(),
    ]);
    DB::table('tenant_memberships')->insert([
        'id' => (string) Str::uuid7(), 'tenant_id' => $runtime['tenant_id'], 'user_id' => $teacher->getKey(),
        'role_key' => 'teacher', 'permissions' => json_encode(['attendance.registers.read'], JSON_THROW_ON_ERROR),
        'status' => 'active', 'accepted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $adminMembership = DB::table('tenant_memberships')->where('user_id', $runtime['actor']->getKey())->value('id');
    app(SubmitStaffAttendanceRegister::class)->handle($runtime['actor'], [
        'attendance_on' => '2026-09-13',
        'entries' => [['tenant_membership_id' => $adminMembership, 'status' => 'present']],
    ], 'teacher-staff-no-entry-register-0001');
    Sanctum::actingAs($teacher, ["tenant:{$runtime['tenant_id']}", 'tenant:access']);
    $this->getJson('/api/v1/academic-operations/attendance?date=2026-09-13', [
        ...$runtime['headers'], 'X-Academic-Session-ID' => $runtime['academic_session_id'],
    ])->assertOk()->assertJsonPath('data.attributes.staff_register', null);
});
