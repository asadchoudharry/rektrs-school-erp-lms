<?php

use App\Domain\Sis\Actions\LinkSisPortalIdentity;
use App\Domain\Sis\Models\Guardian;
use App\Domain\Sis\Models\Household;
use App\Domain\Sis\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('reads the live institution academic hierarchy and capacity', function (): void {
    $context = runtimeTenantContext('academic-structure-read');
    DB::table('academic_sessions')->insert([
        'id' => (string) Str::uuid7(), 'tenant_id' => $context['tenant_id'],
        'institution_id' => $context['institution_id'], 'campus_id' => $context['campus_id'],
        'code' => '2026-27', 'name' => 'Academic Year 2026-27', 'starts_on' => '2026-08-01',
        'ends_on' => '2027-06-30', 'status' => 'active', 'is_current' => true,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->getJson('/api/v1/academics/structure', $context['headers'])
        ->assertOk()
        ->assertJsonPath('data.attributes.totals.campuses', 1)
        ->assertJsonPath('data.attributes.totals.programs', 1)
        ->assertJsonPath('data.attributes.totals.classes', 1)
        ->assertJsonPath('data.attributes.totals.sections', 1)
        ->assertJsonPath('data.attributes.totals.capacity', 35)
        ->assertJsonPath('data.attributes.sessions.0.code', '2026-27');
});

it('links one user to one student with exact replay and returns only that portal learner', function (): void {
    $context = runtimeTenantContext('student-portal-view');
    $household = Household::query()->create([
        'household_number' => 'HH-PORTAL', 'display_name' => 'Portal Family', 'status' => 'active',
    ]);
    $guardian = Guardian::query()->create([
        'household_id' => $household->getKey(), 'given_name' => 'Portal Guardian', 'status' => 'active',
    ]);
    $otherGuardian = Guardian::query()->create([
        'household_id' => $household->getKey(), 'given_name' => 'Private Co-guardian',
        'email_ciphertext' => 'private-co-guardian@example.test', 'status' => 'active',
    ]);
    $student = Student::query()->create([
        'institution_id' => $context['institution_id'], 'household_id' => $household->getKey(),
        'student_number' => 'STU-PORTAL-1', 'given_name' => 'Portal Learner',
        'date_of_birth' => '2014-04-18', 'admitted_on' => '2026-08-01', 'status' => 'active',
    ]);
    DB::table('student_guardians')->insert([
        'id' => (string) Str::uuid7(), 'tenant_id' => $context['tenant_id'],
        'student_id' => $student->getKey(), 'guardian_id' => $guardian->getKey(),
        'relationship' => 'guardian', 'is_primary' => true, 'has_financial_responsibility' => true,
        'can_pick_up' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('student_guardians')->insert([
        'id' => (string) Str::uuid7(), 'tenant_id' => $context['tenant_id'],
        'student_id' => $student->getKey(), 'guardian_id' => $otherGuardian->getKey(),
        'relationship' => 'guardian', 'is_primary' => false, 'has_financial_responsibility' => false,
        'can_pick_up' => false, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $portalUser = User::query()->create([
        'name' => 'Portal Learner', 'email' => 'portal-learner@example.test', 'password' => 'not-used-in-test',
        'status' => 'active', 'email_verified_at' => now(),
    ]);
    DB::table('tenant_memberships')->insert([
        'id' => (string) Str::uuid7(), 'tenant_id' => $context['tenant_id'], 'user_id' => $portalUser->getKey(),
        'role_key' => 'student', 'permissions' => json_encode(['sis.portal.self'], JSON_THROW_ON_ERROR),
        'status' => 'active', 'accepted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    $input = ['user_id' => $portalUser->getKey(), 'role_type' => 'student', 'student_id' => $student->getKey()];
    $action = app(LinkSisPortalIdentity::class);
    expect($action->handle($context['actor'], $input, 'portal-link-student-0001')['replayed'])->toBeFalse()
        ->and($action->handle($context['actor'], $input, 'portal-link-student-0001')['replayed'])->toBeTrue();
    expect(fn () => $action->handle($context['actor'], [...$input, 'student_id' => (string) Str::uuid7()], 'portal-link-student-0001'))
        ->toThrow(ValidationException::class, 'does not match the original request');

    Sanctum::actingAs($portalUser, ["tenant:{$context['tenant_id']}", 'tenant:access']);
    $this->getJson('/api/v1/sis/portal', $context['headers'])
        ->assertOk()
        ->assertJsonPath('data.attributes.role_type', 'student')
        ->assertJsonCount(1, 'data.attributes.students')
        ->assertJsonPath('data.attributes.students.0.id', $student->getKey());

    activateTestTenantContext($context);
    $guardianUser = User::query()->create([
        'name' => 'Portal Guardian', 'email' => 'portal-guardian@example.test', 'password' => 'not-used-in-test',
        'status' => 'active', 'email_verified_at' => now(),
    ]);
    DB::table('tenant_memberships')->insert([
        'id' => (string) Str::uuid7(), 'tenant_id' => $context['tenant_id'], 'user_id' => $guardianUser->getKey(),
        'role_key' => 'guardian', 'permissions' => json_encode(['sis.portal.self'], JSON_THROW_ON_ERROR),
        'status' => 'active', 'accepted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $action->handle($context['actor'], [
        'user_id' => $guardianUser->getKey(), 'role_type' => 'guardian', 'guardian_id' => $guardian->getKey(),
    ], 'portal-link-guardian-0001');

    Sanctum::actingAs($guardianUser, ["tenant:{$context['tenant_id']}", 'tenant:access']);
    $this->getJson('/api/v1/sis/portal', $context['headers'])
        ->assertOk()
        ->assertJsonPath('data.attributes.role_type', 'guardian')
        ->assertJsonCount(1, 'data.attributes.students')
        ->assertJsonCount(1, 'data.attributes.students.0.attributes.guardians')
        ->assertJsonPath('data.attributes.students.0.attributes.guardians.0.id', $guardian->getKey());

    activateTestTenantContext($context);
    $this->assertDatabaseHas('audit_events', ['action' => 'sis.portal.identity.linked']);
});
