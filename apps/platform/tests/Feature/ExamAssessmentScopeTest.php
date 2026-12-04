<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\AcademicOperations\Actions\CreateExamSetup;
use App\Domain\Academics\Actions\CreateSubject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('governs missing and incompatible exam assessment references at both boundaries', function (string $case): void {
    $context = runtimeTenantContext('f2-exam-'.$case);
    $session = f2CreateSession($this, $context);
    $subject = f2CreateSubject($this, $context);
    $offering = $this->postJson(
        '/api/v1/academics/subject-offerings',
        f2OfferingPayload($context, $session, $subject),
        $context['headers'],
    )->assertCreated()->json('data.id');

    $section = $context['section_id'];
    if ($case === 'missing-section') {
        $section = (string) Str::uuid7();
    } elseif ($case === 'missing-offering') {
        $offering = (string) Str::uuid7();
    } elseif ($case === 'other-session') {
        $next = $this->postJson('/api/v1/academics/sessions', [
            'code' => '2027-28',
            'name' => 'Next session',
            'starts_on' => '2027-08-01',
            'ends_on' => '2028-06-30',
            'status' => 'planning',
            'is_current' => false,
        ], $context['headers'])->assertCreated()->json('data.id');
        $offering = $this->postJson(
            '/api/v1/academics/subject-offerings',
            f2OfferingPayload($context, $next, $subject),
            $context['headers'],
        )->assertCreated()->json('data.id');
    } elseif ($case === 'other-section') {
        activateTestTenantContext($context);
        $original = DB::table('academic_sections')->where('id', $section)->first();
        $section = (string) Str::uuid7();
        DB::table('academic_sections')->insert([
            'id' => $section,
            'tenant_id' => $context['tenant_id'],
            'campus_id' => $context['campus_id'],
            'academic_class_id' => $original->academic_class_id,
            'code' => 'OTHER',
            'name' => 'Other section',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    } elseif ($case === 'foreign-offering') {
        $foreign = runtimeTenantContext('f2-exam-foreign');
        $foreignSession = f2CreateSession($this, $foreign);
        $foreignSubject = f2CreateSubject($this, $foreign);
        $offering = $this->postJson(
            '/api/v1/academics/subject-offerings',
            f2OfferingPayload($foreign, $foreignSession, $foreignSubject),
            $foreign['headers'],
        )->assertCreated()->json('data.id');
        \Laravel\Sanctum\Sanctum::actingAs($context['actor'], ["tenant:{$context['tenant_id']}", 'tenant:access']);
    }

    $payload = [
        'name' => 'Term One',
        'code' => 'TERM-1',
        'exam_type' => 'term',
        'starts_on' => '2026-09-01',
        'ends_on' => '2026-09-10',
        'assessments' => [[
            'academic_section_id' => $section,
            'subject_offering_id' => $offering,
            'title' => 'Mathematics',
            'maximum_marks' => '100',
            'pass_marks' => '40',
        ]],
    ];
    $field = $case === 'missing-section' ? 'academic_section_id' : 'subject_offering_id';

    $this->postJson('/api/v1/academic-operations/exams', $payload, [
        ...$context['headers'],
        'X-Academic-Session-ID' => $session,
    ])->assertUnprocessable()->assertJsonValidationErrors(["assessments.0.{$field}"]);

    activateTestTenantContext($context);
    app(TenantContext::class)->initialize(
        tenantId: $context['tenant_id'],
        institutionId: $context['institution_id'],
        campusId: $context['campus_id'],
        academicSessionId: $session,
    );

    expect(fn () => app(CreateExamSetup::class)->handle($context['actor'], $payload))
        ->toThrow(ValidationException::class);
    expect(DB::table('exams')->count())->toBe(0)
        ->and(DB::table('exam_assessments')->count())->toBe(0);
})->with(['missing-section', 'missing-offering', 'other-session', 'other-section', 'foreign-offering']);

it('records the normalized subject name in its audit event', function (): void {
    $context = runtimeTenantContext('f2-audit-name');
    $subject = app(CreateSubject::class)->handle($context['actor'], [
        ...f2SubjectPayload(),
        'name' => '  Mathematics  ',
    ]);

    $event = DB::table('audit_events')
        ->where('aggregate_id', $subject->getKey())
        ->where('action', 'academics.subject.created')
        ->first();

    expect($subject->name)->toBe('Mathematics')
        ->and(json_decode($event->after, true, 512, JSON_THROW_ON_ERROR)['name'])->toBe('Mathematics');
});


it('rejects a grade scale belonging to another tenant institution', function (): void {
    $context = runtimeTenantContext('f2-grade-scale-scope');
    $session = f2CreateSession($this, $context);
    $subject = f2CreateSubject($this, $context);
    $offering = $this->postJson(
        '/api/v1/academics/subject-offerings',
        f2OfferingPayload($context, $session, $subject),
        $context['headers'],
    )->assertCreated()->json('data.id');

    $foreign = runtimeTenantContext('f2-grade-scale-foreign');
    activateTestTenantContext($foreign);
    $gradeScaleId = (string) Str::uuid7();
    DB::table('grade_scales')->insert([
        'id' => $gradeScaleId,
        'tenant_id' => $foreign['tenant_id'],
        'institution_id' => $foreign['institution_id'],
        'name' => 'Foreign scale',
        'code' => 'FOREIGN',
        'bands' => json_encode([], JSON_THROW_ON_ERROR),
        'is_default' => false,
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    Sanctum::actingAs($context['actor'], ["tenant:{$context['tenant_id']}", 'tenant:access']);

    $this->postJson('/api/v1/academic-operations/exams', [
        'name' => 'Term One',
        'code' => 'TERM-1',
        'exam_type' => 'term',
        'grade_scale_id' => $gradeScaleId,
        'starts_on' => '2026-09-01',
        'ends_on' => '2026-09-10',
        'assessments' => [[
            'academic_section_id' => $context['section_id'],
            'subject_offering_id' => $offering,
            'title' => 'Mathematics',
            'maximum_marks' => '100',
            'pass_marks' => '40',
        ]],
    ], [
        ...$context['headers'],
        'X-Academic-Session-ID' => $session,
    ])->assertUnprocessable()->assertJsonValidationErrors(['grade_scale_id']);
});
