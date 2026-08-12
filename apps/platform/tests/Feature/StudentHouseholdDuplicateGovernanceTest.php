<?php

use App\Domain\Sis\Actions\DecideStudentDuplicateReview;
use App\Domain\Sis\Actions\DecideStudentHouseholdTransfer;
use App\Domain\Sis\Actions\RequestStudentDuplicateReview;
use App\Domain\Sis\Actions\RequestStudentHouseholdTransfer;
use App\Domain\Sis\Models\Guardian;
use App\Domain\Sis\Models\Household;
use App\Domain\Sis\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function governanceFixture(string $label): array
{
    $runtime = runtimeTenantContext($label);
    $households = collect(['A', 'B'])->mapWithKeys(function (string $suffix) use ($runtime): array {
        $household = Household::query()->create([
            'household_number' => "HH-{$suffix}", 'display_name' => "Household {$suffix}",
            'primary_language' => 'ur', 'status' => 'active',
        ]);
        $guardian = Guardian::query()->create([
            'household_id' => $household->getKey(), 'given_name' => "Guardian {$suffix}",
            'phone_ciphertext' => "+92300000000{$suffix}",
            'phone_hash' => hash('sha256', "+92300000000{$suffix}"), 'status' => 'active',
        ]);

        return [$suffix => compact('household', 'guardian')];
    });
    $students = collect(['A', 'B'])->mapWithKeys(function (string $suffix) use ($households, $runtime): array {
        $student = Student::query()->create([
            'institution_id' => $runtime['institution_id'],
            'household_id' => $households[$suffix]['household']->getKey(),
            'student_identity_hash' => hash('sha256', $runtime['tenant_id']."|student-{$suffix}"),
            'student_number' => "STU-{$suffix}", 'given_name' => 'Areeba', 'family_name' => "Zahid {$suffix}",
            'date_of_birth' => '2014-04-18', 'admitted_on' => '2026-08-01', 'status' => 'active',
        ]);
        DB::table('student_guardians')->insert([
            'id' => (string) Str::uuid7(), 'tenant_id' => $runtime['tenant_id'],
            'student_id' => $student->getKey(), 'guardian_id' => $households[$suffix]['guardian']->getKey(),
            'relationship' => 'guardian', 'is_primary' => true, 'has_financial_responsibility' => true,
            'can_pick_up' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$suffix => $student];
    });
    $approver = User::query()->create([
        'name' => 'SIS Governance Approver', 'email' => substr(hash('sha256', $label), 0, 12).'governance@example.test',
        'password' => 'not-used-in-test', 'email_verified_at' => now(),
    ]);
    DB::table('tenant_memberships')->insert([
        'id' => (string) Str::uuid7(), 'tenant_id' => $runtime['tenant_id'], 'user_id' => $approver->getKey(),
        'role_key' => 'sis_checker', 'permissions' => json_encode(['*'], JSON_THROW_ON_ERROR),
        'status' => 'active', 'accepted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    return [...$runtime, 'households' => $households, 'students' => $students, 'approver' => $approver];
}

it('transfers household authority once after a separate version-safe decision', function (): void {
    $runtime = governanceFixture('household-governance');
    $student = $runtime['students']['A'];
    $source = $runtime['households']['A']['household'];
    $target = $runtime['households']['B']['household'];
    $guardian = $runtime['households']['B']['guardian'];
    $input = [
        'source_household_id' => $source->getKey(), 'target_household_id' => $target->getKey(),
        'target_primary_guardian_id' => $guardian->getKey(), 'expected_student_version' => 1,
        'expected_source_household_version' => 1, 'expected_target_household_version' => 1,
        'target_relationship' => 'guardian', 'target_financial_responsibility' => true,
        'target_can_pick_up' => true, 'reason' => 'Verified court and guardian authority evidence.',
        'evidence_checksum' => str_repeat('a', 64),
    ];
    $action = app(RequestStudentHouseholdTransfer::class);
    $first = $action->handle($runtime['actor'], $student->getKey(), $input, 'household-transfer-key-0001');
    $replay = $action->handle($runtime['actor'], $student->getKey(), $input, 'household-transfer-key-0001');
    expect($first['replayed'])->toBeFalse()->and($replay['replayed'])->toBeTrue();
    app(DecideStudentHouseholdTransfer::class)->handle($runtime['approver'], $first['request'], 'approved', 'Verified');
    expect($student->refresh()->household_id)->toBe($target->getKey())
        ->and($student->profile_version)->toBe(2)
        ->and(DB::table('student_lifecycle_events')->where('event_type', 'household_transferred')->count())->toBe(1);
});

it('canonicalizes a duplicate without deleting either student or their history', function (): void {
    $runtime = governanceFixture('duplicate-governance');
    $input = [
        'canonical_student_id' => $runtime['students']['A']->getKey(),
        'duplicate_student_id' => $runtime['students']['B']->getKey(),
        'expected_canonical_version' => 1, 'expected_duplicate_version' => 1,
        'matching_signals' => ['same_name', 'manual_document_match'], 'confidence_basis_points' => 8500,
        'reason' => 'Signed admission documents identify one learner.', 'evidence_checksum' => str_repeat('b', 64),
    ];
    $case = app(RequestStudentDuplicateReview::class)->handle(
        $runtime['actor'], $input, 'duplicate-review-key-0001',
    )['case'];
    expect(fn () => app(DecideStudentDuplicateReview::class)->handle(
        $runtime['actor'], $case, 'canonicalize', null,
    ))->toThrow(ValidationException::class, 'different duplicate-review approver');
    app(DecideStudentDuplicateReview::class)->handle($runtime['approver'], $case, 'canonicalize', 'Verified');
    expect(DB::table('students')->count())->toBe(2)
        ->and(DB::table('student_identity_aliases')->where('alias_student_id', $runtime['students']['B']->getKey())->count())->toBe(1)
        ->and($runtime['students']['B']->refresh()->status)->toBe('inactive');
});
