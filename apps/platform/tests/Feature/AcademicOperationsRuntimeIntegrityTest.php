<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\AcademicOperations\Actions\CreateTimetableEntry;
use App\Domain\AcademicOperations\Actions\SubmitAttendanceRegister;
use App\Domain\AcademicOperations\Actions\TransitionExamResults;
use App\Domain\AcademicOperations\Models\Exam;
use App\Domain\Sis\Models\Enrollment;
use App\Domain\Sis\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/** @return array<string, mixed> */
function academicOperationsRuntimeContext(string $label): array
{
    $runtime = runtimeTenantContext($label);
    $sessionId = (string) Str::uuid7();

    DB::table('academic_sessions')->insert([
        'id' => $sessionId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'code' => strtoupper(substr(hash('sha256', $label), 0, 10)),
        'name' => ucfirst($label).' Academic Session',
        'starts_on' => '2026-08-01',
        'ends_on' => '2027-06-30',
        'status' => 'active',
        'is_current' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    app(TenantContext::class)->initialize(
        tenantId: (string) $runtime['tenant_id'],
        institutionId: (string) $runtime['institution_id'],
        campusId: (string) $runtime['campus_id'],
        academicSessionId: $sessionId,
    );

    return [...$runtime, 'academic_session_id' => $sessionId];
}

/** @param array<string, mixed> $runtime */
function academicOperationsChecker(array $runtime): User
{
    $checker = User::query()->create([
        'name' => 'Academic Results Checker',
        'email' => 'checker-'.Str::lower((string) Str::uuid()).'@example.test',
        'password' => 'not-used-in-test',
        'platform_role' => null,
        'email_verified_at' => now(),
    ]);

    DB::table('tenant_memberships')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $runtime['tenant_id'],
        'user_id' => $checker->getKey(),
        'role_key' => 'institution_admin',
        'permissions' => json_encode(['*'], JSON_THROW_ON_ERROR),
        'status' => 'active',
        'accepted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $checker;
}

it('replays a timetable command exactly and rejects changed evidence for the same key', function (): void {
    $runtime = academicOperationsRuntimeContext('academic-timetable-replay');
    $action = app(CreateTimetableEntry::class);
    $payload = [
        'academic_section_id' => $runtime['section_id'],
        'weekday' => 2,
        'starts_at' => '09:00:00',
        'ends_at' => '10:00:00',
        'room_code' => 'R-101',
        'notes' => 'Primary timetable slot',
    ];
    $idempotencyKey = 'academic-timetable-replay-0001';

    $created = $action->handle($runtime['actor'], $payload, $idempotencyKey);
    $replayed = $action->handle($runtime['actor'], $payload, $idempotencyKey);

    expect($created['replayed'])->toBeFalse()
        ->and($replayed['replayed'])->toBeTrue()
        ->and($replayed['entry']->getKey())->toBe($created['entry']->getKey())
        ->and($replayed['conflicts'])->toBe($created['conflicts']);

    expect(fn () => $action->handle(
        $runtime['actor'],
        [...$payload, 'room_code' => 'R-202'],
        $idempotencyKey,
    ))->toThrow(
        ValidationException::class,
        'Timetable replay does not match the original request evidence or actor.',
    );

    expect(DB::table('timetable_entries')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'timetable.entry.scheduled')->count())->toBe(1);
});

it('replays an attendance register exactly and rejects payload drift for the same key', function (): void {
    $runtime = academicOperationsRuntimeContext('academic-attendance-replay');
    $student = Student::query()->create([
        'institution_id' => $runtime['institution_id'],
        'student_number' => 'ATT-0001',
        'given_name' => 'Areeba',
        'family_name' => 'Khan',
        'date_of_birth' => '2014-04-18',
        'admitted_on' => '2026-08-01',
        'status' => 'active',
    ]);
    $enrollment = Enrollment::query()->create([
        'campus_id' => $runtime['campus_id'],
        'academic_session_id' => $runtime['academic_session_id'],
        'academic_section_id' => $runtime['section_id'],
        'student_id' => $student->getKey(),
        'roll_number' => '06-A-01',
        'status' => 'active',
        'started_on' => '2026-08-01',
        'version' => 1,
    ]);
    $action = app(SubmitAttendanceRegister::class);
    $payload = [
        'academic_section_id' => $runtime['section_id'],
        'attendance_on' => '2026-09-13',
        'scope' => 'daily',
        'entries' => [[
            'enrollment_id' => $enrollment->getKey(),
            'status' => 'present',
            'source' => 'manual',
            'recorded_at' => '2026-09-13T08:00:00+05:00',
        ]],
    ];
    $idempotencyKey = 'academic-attendance-replay-0001';

    $created = $action->handle($runtime['actor'], $payload, $idempotencyKey);
    $replayed = $action->handle($runtime['actor'], $payload, $idempotencyKey);

    expect($created['replayed'])->toBeFalse()
        ->and($replayed['replayed'])->toBeTrue()
        ->and($replayed['register']->getKey())->toBe($created['register']->getKey());

    $driftedPayload = $payload;
    $driftedPayload['entries'][0]['status'] = 'absent';

    expect(fn () => $action->handle(
        $runtime['actor'],
        $driftedPayload,
        $idempotencyKey,
    ))->toThrow(
        ValidationException::class,
        'Attendance replay does not match the original request evidence or actor.',
    );

    expect(DB::table('attendance_registers')->count())->toBe(1)
        ->and(DB::table('attendance_entries')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'attendance.register.submitted')->count())->toBe(1);
});

it('keeps exam result transitions monotonic and preserves maker-checker on exact retries', function (): void {
    $runtime = academicOperationsRuntimeContext('academic-exam-transitions');
    $checker = academicOperationsChecker($runtime);
    $exam = Exam::query()->create([
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'academic_session_id' => $runtime['academic_session_id'],
        'name' => 'Term One Examination',
        'code' => 'TERM-1',
        'exam_type' => 'term',
        'status' => 'marks_entry',
        'starts_on' => '2026-09-01',
        'ends_on' => '2026-09-10',
        'weight_basis_points' => 10000,
    ]);
    $action = app(TransitionExamResults::class);

    $locked = $action->handle($runtime['actor'], $exam, 'lock');
    $lockReplay = $action->handle($runtime['actor'], $locked, 'lock');

    expect($locked->status)->toBe('moderation')
        ->and($lockReplay->status)->toBe('moderation')
        ->and((string) $lockReplay->marks_locked_by)->toBe((string) $runtime['actor']->getKey());

    expect(fn () => $action->handle($runtime['actor'], $lockReplay, 'approve'))
        ->toThrow(
            ValidationException::class,
            'Maker-checker control requires a different result approver.',
        );

    $approved = $action->handle($checker, $lockReplay, 'approve');
    $approvalReplay = $action->handle($checker, $approved, 'approve');

    expect($approved->status)->toBe('approved')
        ->and($approvalReplay->status)->toBe('approved')
        ->and((string) $approvalReplay->approved_by)->toBe((string) $checker->getKey());

    expect(fn () => $action->handle($runtime['actor'], $approvalReplay, 'lock'))
        ->toThrow(
            ValidationException::class,
            'Only an exam in marks entry may be locked for moderation.',
        );

    expect(DB::table('audit_events')->where('action', 'exam.results.locked')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'exam.results.approved')->count())->toBe(1);
});
