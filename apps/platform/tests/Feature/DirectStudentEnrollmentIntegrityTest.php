<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Sis\Actions\EnrollStudent;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/** @return array<string, mixed> */
function directEnrollmentRuntime(string $label): array
{
    $runtime = runtimeTenantContext($label);
    $sessionId = (string) Str::uuid7();
    DB::table('academic_sessions')->insert([
        'id' => $sessionId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'code' => '2026-27',
        'name' => 'Academic Year 2026-27',
        'starts_on' => '2026-08-01',
        'ends_on' => '2027-06-30',
        'status' => 'active',
        'is_current' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    app(PostgresTenantScope::class)->activate($runtime['tenant_id']);
    app(TenantContext::class)->initialize(
        tenantId: $runtime['tenant_id'],
        institutionId: $runtime['institution_id'],
        campusId: $runtime['campus_id'],
        academicSessionId: $sessionId,
    );
    $runtime['academic_session_id'] = $sessionId;

    return $runtime;
}

/** @param array<string, mixed> $runtime */
function directEnrollmentSequence(array $runtime, string $code, string $prefix): string
{
    $id = (string) Str::uuid7();
    DB::table('tenant_number_sequences')->insert([
        'id' => $id,
        'tenant_id' => $runtime['tenant_id'],
        'sequence_key_hash' => hash('sha256', "{$runtime['tenant_id']}|{$code}"),
        'sequence_code' => $code,
        'scope_type' => 'tenant',
        'scope_id' => $runtime['tenant_id'],
        'reset_policy' => 'never',
        'format_pattern' => "{$prefix}-{period}-{number}",
        'next_value' => 1,
        'padding_width' => 5,
        'version' => 1,
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $id;
}

/** @param array<string, mixed> $runtime */
function directEnrollmentInput(array $runtime): array
{
    return [
        'student_number_sequence_id' => directEnrollmentSequence($runtime, 'STUDENT', 'STU'),
        'household_number_sequence_id' => directEnrollmentSequence($runtime, 'HOUSEHOLD', 'HH'),
        'period_key' => '2026-27',
        'given_name' => 'Areeba',
        'family_name' => 'Zahid',
        'date_of_birth' => '2014-04-18',
        'admitted_on' => '2026-08-01',
        'household_name' => 'Zahid Family',
        'guardian_given_name' => 'Muhammad',
        'guardian_family_name' => 'Zahid',
        'guardian_email' => 'guardian@example.test',
        'guardian_phone' => '+92 300 1234567',
        'guardian_relationship' => 'father',
        'academic_section_id' => $runtime['section_id'],
        'roll_number' => '06-A-01',
    ];
}

it('allocates server numbers once and permits only the exact enrollment replay', function (): void {
    $runtime = directEnrollmentRuntime('direct-enrollment-replay');
    $input = directEnrollmentInput($runtime);
    $action = app(EnrollStudent::class);
    $key = 'direct-student-enrollment-0001';

    $first = $action->handle($runtime['actor'], $input, $key);
    $second = $action->handle($runtime['actor'], $input, $key);

    expect($first['replayed'])->toBeFalse()
        ->and($second['replayed'])->toBeTrue()
        ->and($second['student']->getKey())->toBe($first['student']->getKey())
        ->and($first['student']->student_number)->toBe('STU-2026-27-00001')
        ->and(DB::table('households')->value('household_number'))->toBe('HH-2026-27-00001')
        ->and(DB::table('tenant_number_allocations')->count())->toBe(2)
        ->and(DB::table('students')->count())->toBe(1)
        ->and(DB::table('enrollments')->count())->toBe(1)
        ->and(DB::table('sis_student_enrollment_receipts')->count())->toBe(1);

    expect(fn () => $action->handle(
        $runtime['actor'],
        [...$input, 'roll_number' => '06-A-02'],
        $key,
    ))->toThrow(ValidationException::class, 'does not match the original payload or scope');
    expect(fn () => $action->handle(
        $runtime['actor'],
        $input,
        'direct-student-enrollment-0002',
    ))->toThrow(ValidationException::class, 'matching student already exists');

    expect(DB::table('tenant_number_allocations')->count())->toBe(2)
        ->and(DB::table('students')->count())->toBe(1)
        ->and(DB::table('enrollments')->count())->toBe(1);
});

it('rejects caller numbers, foreign references and unverifiable legacy keys before allocation', function (): void {
    $runtime = directEnrollmentRuntime('direct-enrollment-invalid');
    $input = directEnrollmentInput($runtime);
    $action = app(EnrollStudent::class);

    expect(fn () => $action->handle(
        $runtime['actor'],
        [...$input, 'student_number' => 'CALLER-001'],
        'direct-caller-number-0001',
    ))->toThrow(ValidationException::class, 'allocated by the server');
    expect(fn () => $action->handle(
        $runtime['actor'],
        [...$input, 'academic_section_id' => (string) Str::uuid7()],
        'direct-foreign-section-0001',
    ))->toThrow(ValidationException::class, 'references are unavailable');

    $legacyKey = 'direct-legacy-enrollment-0001';
    DB::table('idempotency_keys')->insert([
        'id' => (string) Str::uuid7(),
        'scope' => "sis.student.enroll.{$runtime['tenant_id']}",
        'key_hash' => hash('sha256', $legacyKey),
        'resource_type' => 'student',
        'resource_id' => null,
        'created_at' => now(),
        'expires_at' => now()->addDay(),
    ]);
    expect(fn () => $action->handle($runtime['actor'], $input, $legacyKey))
        ->toThrow(ValidationException::class, 'no verifiable request fingerprint');

    expect(DB::table('tenant_number_allocations')->count())->toBe(0)
        ->and(DB::table('students')->count())->toBe(0)
        ->and(DB::table('enrollments')->count())->toBe(0)
        ->and(DB::table('sis_student_enrollment_receipts')->count())->toBe(0);
});
