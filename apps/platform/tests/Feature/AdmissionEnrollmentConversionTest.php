<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Admissions\Actions\ConvertAcceptedAdmission;
use App\Domain\Admissions\Actions\TransitionAdmissionApplication;
use App\Domain\Admissions\Models\AdmissionApplication;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/** @return array<string, mixed> */
function admissionConversionRuntime(string $label): array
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
    $runtime['headers']['X-Academic-Session-ID'] = $sessionId;

    return $runtime;
}

/** @param array<string, mixed> $runtime */
function admissionConversionSequence(array $runtime, string $code, string $prefix): string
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
function acceptedAdmissionForConversion(array $runtime, string $applicant, string $dateOfBirth): AdmissionApplication
{
    return AdmissionApplication::query()->create([
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'academic_program_id' => DB::table('academic_programs')->value('id'),
        'academic_class_id' => DB::table('academic_classes')->value('id'),
        'application_number' => 'APP-'.strtoupper(substr(hash('sha256', $applicant), 0, 10)),
        'applicant_name' => $applicant,
        'date_of_birth' => $dateOfBirth,
        'guardian_name' => 'Zahid Mehmood',
        'guardian_email_encrypted' => 'zahid@example.test',
        'guardian_phone_encrypted' => '+92 300 1234567',
        'source' => 'online',
        'status' => 'accepted',
        'document_checklist' => [],
        'submitted_at' => now()->subDays(3),
        'decided_at' => now()->subDay(),
    ]);
}

/** @param array<string, mixed> $runtime */
function admissionConversionInput(array $runtime): array
{
    return [
        'student_number_sequence_id' => admissionConversionSequence($runtime, 'STUDENT', 'STU'),
        'household_number_sequence_id' => admissionConversionSequence($runtime, 'HOUSEHOLD', 'HH'),
        'family_account_number_sequence_id' => admissionConversionSequence($runtime, 'FAMILY_ACCOUNT', 'FAM'),
        'period_key' => '2026-27',
        'student_given_name' => 'Areeba',
        'student_family_name' => 'Zahid',
        'guardian_given_name' => 'Zahid',
        'guardian_family_name' => 'Mehmood',
        'guardian_relationship' => 'father',
        'academic_section_id' => $runtime['section_id'],
        'admitted_on' => '2026-08-01',
        'roll_number' => '06-A-01',
    ];
}

it('converts an accepted application once and permits only the exact replay', function (): void {
    $runtime = admissionConversionRuntime('admission-convert-replay');
    $application = acceptedAdmissionForConversion($runtime, 'Areeba Zahid', '2014-04-12');
    $input = admissionConversionInput($runtime);
    $action = app(ConvertAcceptedAdmission::class);
    $key = 'admission-conversion-key-0001';

    $first = $action->handle($runtime['actor'], $application, $input, $key);
    $second = $action->handle($runtime['actor'], $application->refresh(), $input, $key);

    expect($first['replayed'])->toBeFalse()
        ->and($second['replayed'])->toBeTrue()
        ->and($second['conversion']->getKey())->toBe($first['conversion']->getKey())
        ->and($second['student']->getKey())->toBe($first['student']->getKey())
        ->and($application->refresh()->status)->toBe('enrolled')
        ->and(DB::table('tenant_number_allocations')->count())->toBe(3)
        ->and(DB::table('households')->count())->toBe(1)
        ->and(DB::table('guardians')->count())->toBe(1)
        ->and(DB::table('students')->count())->toBe(1)
        ->and(DB::table('enrollments')->count())->toBe(1)
        ->and(DB::table('family_accounts')->count())->toBe(1)
        ->and(DB::table('admission_enrollment_conversions')->count())->toBe(1);

    expect(fn () => $action->handle(
        $runtime['actor'],
        $application->refresh(),
        [...$input, 'roll_number' => '06-A-02'],
        $key,
    ))->toThrow(ValidationException::class, 'only the exact original replay is allowed');
    expect(fn () => $action->handle(
        $runtime['actor'],
        $application->refresh(),
        $input,
        'admission-conversion-key-0002',
    ))->toThrow(ValidationException::class, 'only the exact original replay is allowed');

    expect(DB::table('tenant_number_allocations')->count())->toBe(3)
        ->and(DB::table('students')->count())->toBe(1)
        ->and(DB::table('enrollments')->count())->toBe(1)
        ->and(DB::table('family_accounts')->count())->toBe(1);
});

it('rolls back invalid scoped conversion before allocating numbers or creating partial records', function (): void {
    $runtime = admissionConversionRuntime('admission-convert-invalid');
    $application = acceptedAdmissionForConversion($runtime, 'Areeba Zahid', '2014-04-12');
    $validInput = admissionConversionInput($runtime);

    expect(fn () => app(ConvertAcceptedAdmission::class)->handle(
        $runtime['actor'],
        $application,
        [...$validInput, 'student_number' => 'CALLER-STUDENT-001'],
        'admission-conversion-caller-number-0001',
    ))->toThrow(ValidationException::class, 'allocated by the server');

    $input = [
        ...$validInput,
        'academic_section_id' => (string) Str::uuid7(),
    ];

    expect(fn () => app(ConvertAcceptedAdmission::class)->handle(
        $runtime['actor'],
        $application,
        $input,
        'admission-conversion-invalid-0001',
    ))->toThrow(ValidationException::class, 'Conversion references are unavailable');

    expect(DB::table('tenant_number_allocations')->count())->toBe(0)
        ->and(DB::table('households')->count())->toBe(0)
        ->and(DB::table('students')->count())->toBe(0)
        ->and(DB::table('enrollments')->count())->toBe(0)
        ->and(DB::table('family_accounts')->count())->toBe(0)
        ->and(DB::table('admission_enrollment_conversions')->count())->toBe(0)
        ->and($application->refresh()->status)->toBe('accepted');
});

it('reuses one guardian household and family account for a sibling conversion', function (): void {
    $runtime = admissionConversionRuntime('admission-convert-siblings');
    $input = admissionConversionInput($runtime);
    $firstApplication = acceptedAdmissionForConversion($runtime, 'Areeba Zahid', '2014-04-12');
    $secondApplication = acceptedAdmissionForConversion($runtime, 'Hammad Zahid', '2016-09-08');
    $action = app(ConvertAcceptedAdmission::class);

    $first = $action->handle(
        $runtime['actor'],
        $firstApplication,
        $input,
        'admission-conversion-sibling-0001',
    );
    $second = $action->handle(
        $runtime['actor'],
        $secondApplication,
        [
            ...$input,
            'student_given_name' => 'Hammad',
            'roll_number' => '06-A-02',
        ],
        'admission-conversion-sibling-0002',
    );

    expect($second['household']->getKey())->toBe($first['household']->getKey())
        ->and($second['guardian']->getKey())->toBe($first['guardian']->getKey())
        ->and($second['family_account']->getKey())->toBe($first['family_account']->getKey())
        ->and(DB::table('tenant_number_allocations')->count())->toBe(4)
        ->and(DB::table('households')->count())->toBe(1)
        ->and(DB::table('guardians')->count())->toBe(1)
        ->and(DB::table('family_accounts')->count())->toBe(1)
        ->and(DB::table('students')->count())->toBe(2)
        ->and(DB::table('enrollments')->count())->toBe(2)
        ->and(DB::table('admission_enrollment_conversions')->count())->toBe(2);
});

it('blocks the old accepted to enrolled transition that could skip record creation', function (): void {
    $runtime = admissionConversionRuntime('admission-convert-bypass');
    $application = acceptedAdmissionForConversion($runtime, 'Areeba Zahid', '2014-04-12');

    expect(fn () => app(TransitionAdmissionApplication::class)->handle(
        $runtime['actor'],
        $application,
        ['status' => 'enrolled'],
    ))->toThrow(ValidationException::class, 'cannot move from accepted to enrolled');

    expect(DB::table('students')->count())->toBe(0)
        ->and(DB::table('enrollments')->count())->toBe(0)
        ->and(DB::table('family_accounts')->count())->toBe(0)
        ->and($application->refresh()->status)->toBe('accepted');
});
