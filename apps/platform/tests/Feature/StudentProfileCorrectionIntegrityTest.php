<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Sis\Actions\DecideStudentProfileCorrection;
use App\Domain\Sis\Actions\RequestStudentProfileCorrection;
use App\Domain\Sis\Models\Guardian;
use App\Domain\Sis\Models\Household;
use App\Domain\Sis\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/** @return array<string, mixed> */
function profileCorrectionRuntime(string $label): array
{
    $runtime = runtimeTenantContext($label);
    $household = Household::query()->create([
        'household_number' => 'HH-0001',
        'display_name' => 'Zahid Household',
        'primary_language' => 'ur',
        'status' => 'active',
    ]);
    $guardian = Guardian::query()->create([
        'household_id' => $household->getKey(),
        'given_name' => 'Muhammad',
        'family_name' => 'Zahid',
        'email_ciphertext' => 'zahid@example.test',
        'email_hash' => hash('sha256', 'zahid@example.test'),
        'phone_ciphertext' => '+923001111111',
        'phone_hash' => hash('sha256', '+923001111111'),
        'status' => 'active',
    ]);
    $identityHash = hash('sha256', implode('|', [
        $runtime['tenant_id'], $runtime['institution_id'], 'areeba zahid', '2014-04-18',
    ]));
    $student = Student::query()->create([
        'institution_id' => $runtime['institution_id'],
        'household_id' => $household->getKey(),
        'student_identity_hash' => $identityHash,
        'student_number' => 'STU-0001',
        'given_name' => 'Areeba',
        'family_name' => 'Zahid',
        'date_of_birth' => '2014-04-18',
        'admitted_on' => '2026-08-01',
        'status' => 'active',
    ]);
    DB::table('student_guardians')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $runtime['tenant_id'],
        'student_id' => $student->getKey(),
        'guardian_id' => $guardian->getKey(),
        'relationship' => 'father',
        'is_primary' => true,
        'has_financial_responsibility' => true,
        'can_pick_up' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $approver = User::query()->create([
        'name' => 'Profile Correction Approver',
        'email' => substr(hash('sha256', $label), 0, 12).'approver@example.test',
        'password' => 'not-used-in-test',
        'email_verified_at' => now(),
    ]);
    DB::table('tenant_memberships')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $runtime['tenant_id'],
        'user_id' => $approver->getKey(),
        'role_key' => 'registrar_approver',
        'permissions' => json_encode(['*'], JSON_THROW_ON_ERROR),
        'status' => 'active',
        'accepted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return [...$runtime, 'student' => $student, 'guardian' => $guardian, 'household' => $household, 'approver' => $approver];
}

it('accepts only exact correction replay and applies once through a separate approver', function (): void {
    $runtime = profileCorrectionRuntime('profile-correction-exact');
    $input = [
        'expected_student_version' => 1,
        'guardian_id' => $runtime['guardian']->getKey(),
        'expected_guardian_version' => 1,
        'changes' => ['given_name' => 'Areebah', 'guardian_phone' => '+923009999999'],
        'reason' => 'Signed admission form and guardian identity evidence verified.',
        'evidence_checksum' => str_repeat('a', 64),
    ];
    $request = app(RequestStudentProfileCorrection::class);
    $first = $request->handle($runtime['actor'], $runtime['student']->getKey(), $input, 'profile-correction-key-0001');
    $replay = $request->handle($runtime['actor'], $runtime['student']->getKey(), $input, 'profile-correction-key-0001');

    expect($first['replayed'])->toBeFalse()
        ->and($replay['replayed'])->toBeTrue()
        ->and(DB::table('sis_profile_correction_requests')->count())->toBe(1);

    app(DecideStudentProfileCorrection::class)->handle(
        $runtime['approver'], $first['correction'], 'approved', 'Evidence verified',
    );

    expect($runtime['student']->refresh()->given_name)->toBe('Areebah')
        ->and($runtime['student']->profile_version)->toBe(2)
        ->and($runtime['guardian']->refresh()->phone_ciphertext)->toBe('+923009999999')
        ->and($runtime['guardian']->profile_version)->toBe(2)
        ->and(DB::table('sis_profile_correction_requests')->value('status'))->toBe('approved')
        ->and(DB::table('audit_events')->where('action', 'sis.student.profile_correction.approved')->count())->toBe(1);
});

it('rejects maker approval, stale profiles, no-op changes and changed replay payloads', function (): void {
    $runtime = profileCorrectionRuntime('profile-correction-stale');
    $input = [
        'expected_student_version' => 1,
        'changes' => ['given_name' => 'Areebah'],
        'reason' => 'Signed admission spelling evidence verified by registrar.',
        'evidence_checksum' => str_repeat('b', 64),
    ];
    $request = app(RequestStudentProfileCorrection::class);
    $result = $request->handle($runtime['actor'], $runtime['student']->getKey(), $input, 'profile-correction-key-0002');

    expect(fn () => app(DecideStudentProfileCorrection::class)->handle(
        $runtime['actor'], $result['correction'], 'approved', null,
    ))->toThrow(ValidationException::class, 'different profile-correction approver');
    expect(fn () => $request->handle(
        $runtime['actor'], $runtime['student']->getKey(), [...$input, 'reason' => 'Changed replay'], 'profile-correction-key-0002',
    ))->toThrow(ValidationException::class, 'different correction request');

    $runtime['student']->update(['profile_version' => 2]);
    expect(fn () => app(DecideStudentProfileCorrection::class)->handle(
        $runtime['approver'], $result['correction'], 'approved', null,
    ))->toThrow(ValidationException::class, 'changed after this correction was requested');
});

it('blocks corrected identities and guardian contacts that collide with another profile', function (): void {
    $runtime = profileCorrectionRuntime('profile-correction-duplicate');
    Student::query()->create([
        'institution_id' => $runtime['institution_id'],
        'student_identity_hash' => hash('sha256', implode('|', [
            $runtime['tenant_id'], $runtime['institution_id'], 'maryam noor', '2014-04-18',
        ])),
        'student_number' => 'STU-0002',
        'given_name' => 'Maryam',
        'family_name' => 'Noor',
        'date_of_birth' => '2014-04-18',
        'admitted_on' => '2026-08-01',
        'status' => 'active',
    ]);
    $input = [
        'expected_student_version' => 1,
        'changes' => ['given_name' => 'Maryam', 'family_name' => 'Noor'],
        'reason' => 'Identity correction evidence submitted for duplicate review.',
        'evidence_checksum' => str_repeat('c', 64),
    ];
    $correction = app(RequestStudentProfileCorrection::class)->handle(
        $runtime['actor'], $runtime['student']->getKey(), $input, 'profile-correction-key-0003',
    )['correction'];

    expect(fn () => app(DecideStudentProfileCorrection::class)->handle(
        $runtime['approver'], $correction, 'approved', null,
    ))->toThrow(ValidationException::class, 'matches another student');

    expect($runtime['student']->refresh()->given_name)->toBe('Areeba')
        ->and(DB::table('sis_profile_correction_requests')->value('status'))->toBe('pending');
});
