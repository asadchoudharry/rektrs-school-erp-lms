<?php

use App\Domain\Sis\Actions\LinkSisPortalIdentity;
use App\Domain\Sis\Models\Guardian;
use App\Domain\Sis\Models\Household;
use App\Domain\Sis\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function parentPortalFixture(string $label): array
{
    $context = runtimeTenantContext($label);
    $household = Household::query()->create([
        'household_number' => 'HH-P4', 'display_name' => 'Synthetic Family', 'status' => 'active',
    ]);
    $guardian = Guardian::query()->create([
        'household_id' => $household->getKey(), 'given_name' => 'Synthetic Guardian', 'status' => 'active',
    ]);
    $other = Guardian::query()->create([
        'household_id' => $household->getKey(), 'given_name' => 'Private Guardian',
        'email_ciphertext' => 'private-p4@example.test', 'status' => 'active',
    ]);
    $students = [];
    foreach (['Alpha', 'Beta', 'Unrelated'] as $name) {
        $students[] = Student::query()->create([
            'institution_id' => $context['institution_id'], 'household_id' => $household->getKey(),
            'student_number' => 'P4-'.$name, 'given_name' => $name,
            'admitted_on' => '2026-08-01', 'status' => 'active',
        ]);
    }
    foreach ([[$students[0], $guardian], [$students[1], $guardian], [$students[0], $other], [$students[2], $other]] as [$student, $adult]) {
        DB::table('student_guardians')->insert([
            'id' => (string) Str::uuid7(), 'tenant_id' => $context['tenant_id'],
            'student_id' => $student->getKey(), 'guardian_id' => $adult->getKey(),
            'relationship' => 'guardian', 'is_primary' => false, 'has_financial_responsibility' => false,
            'can_pick_up' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
    $user = User::query()->create([
        'name' => 'Synthetic Parent', 'email' => $label.'@example.test', 'password' => 'not-used-in-test',
        'status' => 'active', 'email_verified_at' => now(),
    ]);
    DB::table('tenant_memberships')->insert([
        'id' => (string) Str::uuid7(), 'tenant_id' => $context['tenant_id'], 'user_id' => $user->getKey(),
        'role_key' => 'guardian', 'permissions' => json_encode(['sis.portal.self'], JSON_THROW_ON_ERROR),
        'status' => 'active', 'accepted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    app(LinkSisPortalIdentity::class)->handle($context['actor'], [
        'user_id' => $user->getKey(), 'role_type' => 'guardian', 'guardian_id' => $guardian->getKey(),
    ], 'p4-parent-identity-link-'.$label);
    Sanctum::actingAs($user, ["tenant:{$context['tenant_id']}", 'tenant:access']);

    return ['context' => $context, 'user' => $user, 'guardian' => $guardian, 'other' => $other, 'students' => $students];
}

it('P4-T01 returns linked learners to a guardian', function (): void {
    $f = parentPortalFixture('p4-linked');
    $this->getJson('/api/v1/sis/portal', $f['context']['headers'])
        ->assertOk()->assertJsonPath('data.attributes.role_type', 'guardian')
        ->assertJsonCount(2, 'data.attributes.students')
        ->assertJsonPath('data.attributes.students.0.id', $f['students'][0]->getKey())
        ->assertJsonPath('data.attributes.students.1.id', $f['students'][1]->getKey());
});

it('P4-T02 excludes unrelated learners even inside the same household', function (): void {
    $f = parentPortalFixture('p4-unrelated');
    $this->getJson('/api/v1/sis/portal', $f['context']['headers'])
        ->assertOk()->assertJsonMissing(['id' => $f['students'][2]->getKey()]);
});

it('P4-T03 rejects a foreign tenant context', function (): void {
    $f = parentPortalFixture('p4-tenant-a');
    $other = runtimeTenantContext('p4-tenant-b');
    Sanctum::actingAs($f['user'], ["tenant:{$f['context']['tenant_id']}", 'tenant:access']);
    $response = $this->getJson('/api/v1/sis/portal', $other['headers']);
    expect($response->status())->toBeIn([403, 404]);
});

it('P4-T04 returns distinct learner identifiers and details for selection', function (): void {
    $f = parentPortalFixture('p4-selection');
    $this->getJson('/api/v1/sis/portal', $f['context']['headers'])->assertOk()
        ->assertJsonPath('data.attributes.students.0.attributes.student_number', 'P4-Alpha')
        ->assertJsonPath('data.attributes.students.1.attributes.student_number', 'P4-Beta');
});

it('P4-T05 removes a learner from subsequent reads when the relationship is removed', function (): void {
    $f = parentPortalFixture('p4-revoked');
    $this->getJson('/api/v1/sis/portal', $f['context']['headers'])->assertOk()
        ->assertJsonCount(2, 'data.attributes.students');
    activateTestTenantContext($f['context']);
    DB::table('student_guardians')->where('guardian_id', $f['guardian']->getKey())
        ->where('student_id', $f['students'][0]->getKey())->delete();
    $this->getJson('/api/v1/sis/portal', $f['context']['headers'])->assertOk()
        ->assertJsonCount(1, 'data.attributes.students')
        ->assertJsonPath('data.attributes.students.0.id', $f['students'][1]->getKey());
});

it('P4-T06 denies a guardian with no remaining learner links', function (): void {
    $f = parentPortalFixture('p4-empty');
    DB::table('student_guardians')->where('guardian_id', $f['guardian']->getKey())->delete();
    $this->getJson('/api/v1/sis/portal', $f['context']['headers'])->assertNotFound();
});

it('P4-T07 does not disclose another guardian identity or contact', function (): void {
    $f = parentPortalFixture('p4-private');
    $response = $this->getJson('/api/v1/sis/portal', $f['context']['headers'])->assertOk()
        ->assertJsonCount(1, 'data.attributes.students.0.attributes.guardians')
        ->assertJsonPath('data.attributes.students.0.attributes.guardians.0.id', $f['guardian']->getKey());
    expect($response->getContent())->not->toContain('private-p4@example.test');
});

it('P4-T08 denies portal reads after the linked identity is disabled', function (): void {
    $f = parentPortalFixture('p4-disabled');
    DB::table('sis_portal_identities')->where('user_id', $f['user']->getKey())->update(['status' => 'inactive']);
    $this->getJson('/api/v1/sis/portal', $f['context']['headers'])->assertNotFound();
});
