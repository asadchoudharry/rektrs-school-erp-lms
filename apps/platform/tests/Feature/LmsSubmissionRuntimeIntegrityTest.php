<?php

use App\Domain\Learning\Actions\SubmitLmsAssignment;
use App\Domain\Learning\Models\LmsAssignment;
use App\Domain\Learning\Models\LmsCourse;
use App\Domain\Learning\Models\LmsEnrollment;
use App\Domain\Sis\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

it('allows only the exact LMS assignment replay and prevents duplicate attempt identities', function (): void {
    $runtime = runtimeTenantContext('lms-submission-replay');
    $academicSessionId = (string) Str::uuid7();
    DB::table('academic_sessions')->insert([
        'id' => $academicSessionId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'code' => 'AY-2026-27',
        'name' => 'Academic Year 2026-27',
        'starts_on' => '2026-08-01',
        'ends_on' => '2027-07-31',
        'status' => 'active',
        'is_current' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $student = Student::query()->create([
        'institution_id' => $runtime['institution_id'],
        'student_number' => 'LMS-STUDENT-001',
        'given_name' => 'Mariam',
        'admitted_on' => '2026-08-01',
        'status' => 'active',
    ]);

    $course = LmsCourse::query()->create([
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'academic_session_id' => $academicSessionId,
        'code' => 'LMS-RUNTIME-001',
        'title' => 'Runtime Integrity',
        'version' => 1,
        'status' => 'published',
        'content_checksum' => hash('sha256', 'runtime-course'),
        'completion_policy' => [],
        'standards' => [],
        'created_by' => $runtime['actor']->getKey(),
        'published_by' => $runtime['actor']->getKey(),
        'published_at' => now(),
    ]);

    LmsEnrollment::query()->create([
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'academic_session_id' => $academicSessionId,
        'lms_course_id' => $course->getKey(),
        'student_id' => $student->getKey(),
        'enrollment_key' => 'lms-runtime-enrollment-0001',
        'status' => 'active',
        'progress_basis_points' => 0,
        'enrolled_by' => $runtime['actor']->getKey(),
        'enrolled_at' => now(),
    ]);

    $assignment = LmsAssignment::query()->create([
        'lms_course_id' => $course->getKey(),
        'title' => 'Runtime Assignment',
        'instructions_checksum' => hash('sha256', 'runtime-assignment'),
        'max_score_basis_points' => 10000,
        'attempt_limit' => 2,
        'status' => 'published',
        'rubric' => [],
        'created_by' => $runtime['actor']->getKey(),
    ]);

    $action = app(SubmitLmsAssignment::class);
    $input = [
        'student_id' => $student->getKey(),
        'attempt_number' => 1,
        'idempotency_key' => 'lms-submission-runtime-0001',
        'artifact_reference' => 'tenant/runtime/submission.pdf',
        'artifact_checksum' => hash('sha256', 'artifact-one'),
        'answer_checksum' => hash('sha256', 'answer-one'),
    ];

    $first = $action->handle($runtime['actor'], $assignment, $input);
    $replayed = $action->handle($runtime['actor'], $assignment, $input);

    expect($first['replayed'])->toBeFalse()
        ->and($replayed['replayed'])->toBeTrue()
        ->and($replayed['submission']->getKey())->toBe($first['submission']->getKey())
        ->and(DB::table('lms_submissions')->count())->toBe(1)
        ->and(DB::table('audit_events')
            ->where('action', 'lms.assignment.submitted')
            ->where('aggregate_id', $first['submission']->getKey())
            ->count())->toBe(1);

    expect(fn () => $action->handle(
        $runtime['actor'],
        $assignment,
        [...$input, 'answer_checksum' => hash('sha256', 'changed-answer')],
    ))->toThrow(
        ValidationException::class,
        'Submission replay does not match the original assignment, learner, attempt, actor or evidence.',
    );

    expect(fn () => $action->handle(
        $runtime['actor'],
        $assignment,
        [...$input, 'idempotency_key' => 'lms-submission-runtime-0002'],
    ))->toThrow(
        ValidationException::class,
        'This assignment attempt already exists under a different idempotency key.',
    );

    expect(DB::table('lms_submissions')->count())->toBe(1);
});

it('revalidates assignment and enrollment state under the submission transaction', function (): void {
    $runtime = runtimeTenantContext('lms-submission-state');
    $academicSessionId = (string) Str::uuid7();
    DB::table('academic_sessions')->insert([
        'id' => $academicSessionId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'code' => 'AY-2026-27',
        'name' => 'Academic Year 2026-27',
        'starts_on' => '2026-08-01',
        'ends_on' => '2027-07-31',
        'status' => 'active',
        'is_current' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $student = Student::query()->create([
        'institution_id' => $runtime['institution_id'],
        'student_number' => 'LMS-STUDENT-002',
        'given_name' => 'Hamza',
        'admitted_on' => '2026-08-01',
        'status' => 'active',
    ]);

    $course = LmsCourse::query()->create([
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'academic_session_id' => $academicSessionId,
        'code' => 'LMS-RUNTIME-002',
        'title' => 'Runtime State',
        'version' => 1,
        'status' => 'published',
        'content_checksum' => hash('sha256', 'runtime-course-state'),
        'completion_policy' => [],
        'standards' => [],
        'created_by' => $runtime['actor']->getKey(),
        'published_by' => $runtime['actor']->getKey(),
        'published_at' => now(),
    ]);

    LmsEnrollment::query()->create([
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'academic_session_id' => $academicSessionId,
        'lms_course_id' => $course->getKey(),
        'student_id' => $student->getKey(),
        'enrollment_key' => 'lms-runtime-enrollment-0002',
        'status' => 'inactive',
        'progress_basis_points' => 0,
        'enrolled_by' => $runtime['actor']->getKey(),
        'enrolled_at' => now(),
    ]);

    $assignment = LmsAssignment::query()->create([
        'lms_course_id' => $course->getKey(),
        'title' => 'Runtime Assignment State',
        'instructions_checksum' => hash('sha256', 'runtime-assignment-state'),
        'max_score_basis_points' => 10000,
        'attempt_limit' => 1,
        'status' => 'published',
        'rubric' => [],
        'created_by' => $runtime['actor']->getKey(),
    ]);

    expect(fn () => app(SubmitLmsAssignment::class)->handle(
        $runtime['actor'],
        $assignment,
        [
            'student_id' => $student->getKey(),
            'attempt_number' => 1,
            'idempotency_key' => 'lms-submission-runtime-state-0001',
            'answer_checksum' => hash('sha256', 'state-answer'),
        ],
    ))->toThrow(
        ValidationException::class,
        'An active course enrollment is required.',
    );

    expect(DB::table('lms_submissions')->count())->toBe(0);
});
