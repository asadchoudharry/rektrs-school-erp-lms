<?php

use App\Domain\Learning\Actions\IssueLearningCertificate;
use App\Domain\Learning\Models\LearningCertificateTemplate;
use App\Domain\Learning\Models\LmsCourse;
use App\Domain\Learning\Models\LmsGradebookEntry;
use App\Domain\Sis\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

it('allows only the exact learning certificate replay without duplicate audit evidence', function (): void {
    $runtime = runtimeTenantContext('learning-certificate-replay');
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

    $maker = User::query()->create([
        'name' => 'Certificate Template Maker',
        'email' => 'certificate-maker-'.Str::lower((string) Str::uuid()).'@example.test',
        'password' => 'not-used-in-test',
        'platform_role' => null,
        'email_verified_at' => now(),
    ]);

    $student = Student::query()->create([
        'institution_id' => $runtime['institution_id'],
        'student_number' => 'CERT-STUDENT-001',
        'given_name' => 'Ayesha',
        'admitted_on' => '2026-08-01',
        'status' => 'active',
    ]);

    $course = LmsCourse::query()->create([
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'academic_session_id' => $academicSessionId,
        'code' => 'CERT-COURSE-001',
        'title' => 'Certificate Runtime Course',
        'version' => 1,
        'status' => 'published',
        'content_checksum' => hash('sha256', 'certificate-runtime-course'),
        'completion_policy' => [],
        'standards' => [],
        'created_by' => $maker->getKey(),
        'published_by' => $runtime['actor']->getKey(),
        'published_at' => now(),
    ]);

    $template = LearningCertificateTemplate::query()->create([
        'institution_id' => $runtime['institution_id'],
        'template_key' => 'certificate-runtime',
        'title' => 'Runtime Certificate',
        'version' => 1,
        'layout_checksum' => hash('sha256', 'certificate-layout'),
        'completion_policy' => [],
        'status' => 'published',
        'created_by' => $maker->getKey(),
        'published_by' => $runtime['actor']->getKey(),
        'published_at' => now(),
    ]);

    LmsGradebookEntry::query()->create([
        'institution_id' => $runtime['institution_id'],
        'academic_session_id' => $academicSessionId,
        'lms_course_id' => $course->getKey(),
        'student_id' => $student->getKey(),
        'source_type' => 'assignment_submission',
        'source_id' => (string) Str::uuid7(),
        'score_basis_points' => 8800,
        'grading_version' => 1,
        'status' => 'published',
        'recorded_by' => $runtime['actor']->getKey(),
        'published_at' => now(),
    ]);

    $input = [
        'student_id' => $student->getKey(),
        'issuance_key' => 'certificate-issuance-runtime-0001',
        'verification_hash' => hash('sha256', 'verification-one'),
        'evidence_checksum' => hash('sha256', 'evidence-one'),
    ];
    $action = app(IssueLearningCertificate::class);

    $first = $action->handle($runtime['actor'], $template, $course, $input);
    $replayed = $action->handle($runtime['actor'], $template, $course, $input);

    expect($first['replayed'])->toBeFalse()
        ->and($replayed['replayed'])->toBeTrue()
        ->and($replayed['issuance']->getKey())->toBe($first['issuance']->getKey())
        ->and(DB::table('learning_certificate_issuances')->count())->toBe(1)
        ->and(DB::table('audit_events')
            ->where('action', 'lms.certificate.queued')
            ->where('aggregate_id', $first['issuance']->getKey())
            ->count())->toBe(1);

    expect(fn () => $action->handle(
        $runtime['actor'],
        $template,
        $course,
        [...$input, 'verification_hash' => hash('sha256', 'verification-changed')],
    ))->toThrow(
        ValidationException::class,
        'Certificate identity was replayed with different template, course, learner, evidence, verification or approver.',
    );
});

it('preserves certificate maker-checker enforcement', function (): void {
    $runtime = runtimeTenantContext('learning-certificate-maker-checker');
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
        'student_number' => 'CERT-STUDENT-002',
        'given_name' => 'Bilal',
        'admitted_on' => '2026-08-01',
        'status' => 'active',
    ]);

    $course = LmsCourse::query()->create([
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'academic_session_id' => $academicSessionId,
        'code' => 'CERT-COURSE-002',
        'title' => 'Certificate Maker Checker',
        'version' => 1,
        'status' => 'published',
        'content_checksum' => hash('sha256', 'certificate-maker-checker-course'),
        'completion_policy' => [],
        'standards' => [],
        'created_by' => $runtime['actor']->getKey(),
        'published_by' => $runtime['actor']->getKey(),
        'published_at' => now(),
    ]);

    $template = LearningCertificateTemplate::query()->create([
        'institution_id' => $runtime['institution_id'],
        'template_key' => 'certificate-maker-checker',
        'title' => 'Maker Checker Certificate',
        'version' => 1,
        'layout_checksum' => hash('sha256', 'certificate-maker-checker-layout'),
        'completion_policy' => [],
        'status' => 'published',
        'created_by' => $runtime['actor']->getKey(),
        'published_by' => $runtime['actor']->getKey(),
        'published_at' => now(),
    ]);

    LmsGradebookEntry::query()->create([
        'institution_id' => $runtime['institution_id'],
        'academic_session_id' => $academicSessionId,
        'lms_course_id' => $course->getKey(),
        'student_id' => $student->getKey(),
        'source_type' => 'assignment_submission',
        'source_id' => (string) Str::uuid7(),
        'score_basis_points' => 9000,
        'grading_version' => 1,
        'status' => 'published',
        'recorded_by' => $runtime['actor']->getKey(),
        'published_at' => now(),
    ]);

    expect(fn () => app(IssueLearningCertificate::class)->handle(
        $runtime['actor'],
        $template,
        $course,
        [
            'student_id' => $student->getKey(),
            'issuance_key' => 'certificate-issuance-runtime-0002',
            'verification_hash' => hash('sha256', 'verification-two'),
            'evidence_checksum' => hash('sha256', 'evidence-two'),
        ],
    ))->toThrow(
        ValidationException::class,
        'Maker-checker control requires a different certificate issuer.',
    );

    expect(DB::table('learning_certificate_issuances')->count())->toBe(0);
});
