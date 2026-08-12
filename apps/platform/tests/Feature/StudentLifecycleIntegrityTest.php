<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Sis\Actions\TransitionStudentLifecycle;
use App\Domain\Sis\Models\Enrollment;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/** @return array<string, mixed> */
function studentLifecycleRuntime(string $label): array
{
    $runtime = runtimeTenantContext($label);
    $currentSessionId = (string) Str::uuid7();
    $targetSessionId = (string) Str::uuid7();
    foreach ([
        [$currentSessionId, '2026-27', '2026-08-01', '2027-06-30', 'active'],
        [$targetSessionId, '2027-28', '2027-08-01', '2028-06-30', 'planning'],
    ] as [$id, $code, $startsOn, $endsOn, $status]) {
        DB::table('academic_sessions')->insert([
            'id' => $id,
            'tenant_id' => $runtime['tenant_id'],
            'institution_id' => $runtime['institution_id'],
            'campus_id' => $runtime['campus_id'],
            'code' => $code,
            'name' => "Academic Year {$code}",
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
            'status' => $status,
            'is_current' => $status === 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
    app(PostgresTenantScope::class)->activate($runtime['tenant_id']);
    app(TenantContext::class)->initialize(
        tenantId: $runtime['tenant_id'],
        institutionId: $runtime['institution_id'],
        campusId: $runtime['campus_id'],
        academicSessionId: $currentSessionId,
    );

    $studentId = (string) Str::uuid7();
    DB::table('students')->insert([
        'id' => $studentId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'student_number' => 'LIFECYCLE-001',
        'given_name' => 'Areeba',
        'family_name' => 'Zahid',
        'date_of_birth' => '2014-04-18',
        'admitted_on' => '2026-08-01',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $enrollmentId = (string) Str::uuid7();
    DB::table('enrollments')->insert([
        'id' => $enrollmentId,
        'tenant_id' => $runtime['tenant_id'],
        'campus_id' => $runtime['campus_id'],
        'academic_session_id' => $currentSessionId,
        'academic_section_id' => $runtime['section_id'],
        'student_id' => $studentId,
        'roll_number' => '06-A-01',
        'status' => 'active',
        'started_on' => '2026-08-01',
        'version' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return [
        ...$runtime,
        'student_id' => $studentId,
        'enrollment_id' => $enrollmentId,
        'current_session_id' => $currentSessionId,
        'target_session_id' => $targetSessionId,
    ];
}

/** @param array<string, mixed> $runtime */
function studentTransferCommand(array $runtime): array
{
    return [
        'expected_enrollment_id' => $runtime['enrollment_id'],
        'expected_enrollment_version' => 1,
        'target_campus_id' => $runtime['campus_id'],
        'target_academic_session_id' => $runtime['target_session_id'],
        'target_academic_section_id' => $runtime['section_id'],
        'effective_on' => '2027-08-01',
        'roll_number' => '07-A-01',
        'reason' => 'Approved progression transfer',
    ];
}

it('binds every lifecycle key to one exact command and one durable receipt', function (): void {
    $runtime = studentLifecycleRuntime('lifecycle-exact-replay');
    $input = studentTransferCommand($runtime);
    $action = app(TransitionStudentLifecycle::class);
    $key = 'student-lifecycle-transfer-0001';

    $first = $action->handle($runtime['actor'], $runtime['student_id'], 'transfer', $input, $key);
    $second = $action->handle($runtime['actor'], $runtime['student_id'], 'transfer', $input, $key);

    expect($first['replayed'])->toBeFalse()
        ->and($second['replayed'])->toBeTrue()
        ->and($second['student']->getKey())->toBe($first['student']->getKey())
        ->and(DB::table('sis_student_lifecycle_operation_receipts')->count())->toBe(1)
        ->and(DB::table('student_lifecycle_events')->where('event_type', 'transferred')->count())->toBe(1)
        ->and(DB::table('enrollments')->count())->toBe(2);

    expect(fn () => $action->handle(
        $runtime['actor'],
        $runtime['student_id'],
        'transfer',
        [...$input, 'reason' => 'Changed command'],
        $key,
    ))->toThrow(ValidationException::class, 'does not match the original command or scope');
    expect(fn () => $action->handle(
        $runtime['actor'],
        $runtime['student_id'],
        'graduation',
        [
            'expected_enrollment_id' => $runtime['enrollment_id'],
            'expected_enrollment_version' => 1,
            'effective_on' => '2027-08-01',
            'reason' => 'Changed transition',
        ],
        $key,
    ))->toThrow(ValidationException::class, 'does not match the original command or scope');
});

it('rejects stale enrollment preconditions and keeps graduation terminal', function (): void {
    $runtime = studentLifecycleRuntime('lifecycle-stale-terminal');
    $action = app(TransitionStudentLifecycle::class);
    $transfer = $action->handle(
        $runtime['actor'],
        $runtime['student_id'],
        'transfer',
        studentTransferCommand($runtime),
        'student-lifecycle-transfer-0002',
    );
    /** @var Enrollment $activeEnrollment */
    $activeEnrollment = $transfer['student']->enrollments()
        ->where('status', 'active')
        ->firstOrFail();

    expect(fn () => $action->handle(
        $runtime['actor'],
        $runtime['student_id'],
        'withdrawal',
        [
            'expected_enrollment_id' => $runtime['enrollment_id'],
            'expected_enrollment_version' => 1,
            'effective_on' => '2027-09-01',
            'reason' => 'Stale browser command',
        ],
        'student-lifecycle-stale-0001',
    ))->toThrow(ValidationException::class, 'precondition is stale');

    $action->handle(
        $runtime['actor'],
        $runtime['student_id'],
        'graduation',
        [
            'expected_enrollment_id' => $activeEnrollment->getKey(),
            'expected_enrollment_version' => $activeEnrollment->version,
            'effective_on' => '2028-06-30',
            'reason' => 'Program requirements completed',
        ],
        'student-lifecycle-graduation-0001',
    );
    $graduatedEnrollment = Enrollment::query()
        ->whereKey($activeEnrollment->getKey())
        ->firstOrFail();

    expect(fn () => $action->handle(
        $runtime['actor'],
        $runtime['student_id'],
        'readmission',
        [
            'expected_enrollment_id' => $graduatedEnrollment->getKey(),
            'expected_enrollment_version' => $graduatedEnrollment->version,
            'target_campus_id' => $runtime['campus_id'],
            'target_academic_session_id' => $runtime['target_session_id'],
            'target_academic_section_id' => $runtime['section_id'],
            'effective_on' => '2028-06-30',
            'reason' => 'Unsafe terminal-state reversal',
        ],
        'student-lifecycle-readmit-0001',
    ))->toThrow(ValidationException::class, 'current status does not allow readmission');

    expect(DB::table('sis_student_lifecycle_operation_receipts')->count())->toBe(2)
        ->and(DB::table('enrollments')->count())->toBe(2)
        ->and(DB::table('students')->value('status'))->toBe('graduated');
});

it('fails closed on foreign targets, unsafe keys and unverifiable legacy commands', function (): void {
    $runtime = studentLifecycleRuntime('lifecycle-invalid');
    $action = app(TransitionStudentLifecycle::class);
    $input = studentTransferCommand($runtime);

    expect(fn () => $action->handle(
        $runtime['actor'],
        $runtime['student_id'],
        'transfer',
        [...$input, 'target_academic_session_id' => (string) Str::uuid7()],
        'student-lifecycle-foreign-0001',
    ))->toThrow(ValidationException::class, 'references are unavailable');
    expect(fn () => $action->handle(
        $runtime['actor'],
        $runtime['student_id'],
        'transfer',
        $input,
        str_repeat('x', 181),
    ))->toThrow(ValidationException::class, 'between 16 and 180 characters');
    expect(fn () => $action->handle(
        $runtime['actor'],
        $runtime['student_id'],
        'transfer',
        [...$input, 'request_fingerprint' => str_repeat('a', 64)],
        'student-lifecycle-injected-0001',
    ))->toThrow(ValidationException::class, 'controlled by the server');

    $legacyKey = 'student-lifecycle-legacy-0001';
    DB::table('idempotency_keys')->insert([
        'id' => (string) Str::uuid7(),
        'scope' => "sis.student.transfer.{$runtime['tenant_id']}.{$runtime['student_id']}",
        'key_hash' => hash('sha256', $legacyKey),
        'resource_type' => 'student',
        'resource_id' => $runtime['student_id'],
        'created_at' => now(),
        'expires_at' => now()->addDay(),
    ]);
    expect(fn () => $action->handle(
        $runtime['actor'],
        $runtime['student_id'],
        'transfer',
        $input,
        $legacyKey,
    ))->toThrow(ValidationException::class, 'no verifiable command fingerprint');

    expect(DB::table('sis_student_lifecycle_operation_receipts')->count())->toBe(0)
        ->and(DB::table('student_lifecycle_events')->count())->toBe(0)
        ->and(DB::table('enrollments')->count())->toBe(1)
        ->and(DB::table('students')->value('status'))->toBe('active');
});
