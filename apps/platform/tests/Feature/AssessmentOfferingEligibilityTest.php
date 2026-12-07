<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('rejects invalid exam assessment combinations atomically', function (string $case, string $field): void {
    $context = runtimeTenantContext('f2-assessment-'.$case);
    $session = f2CreateSession($this, $context);
    $subject = f2CreateSubject($this, $context);
    $offering = $this->postJson(
        '/api/v1/academics/subject-offerings',
        f2OfferingPayload($context, $session, $subject),
        $context['headers'],
    )->assertCreated()->json('data.id');

    $assessment = [
        'academic_section_id' => $context['section_id'],
        'subject_offering_id' => $offering,
        'title' => 'Mathematics',
        'maximum_marks' => '100',
        'pass_marks' => '40',
    ];

    if ($case === 'inactive') {
        activateTestTenantContext($context);
        DB::table('subject_offerings')->where('id', $offering)->update(['status' => 'inactive']);
    } elseif ($case === 'zero-maximum') {
        $assessment['maximum_marks'] = '0';
    } elseif ($case === 'pass-exceeds') {
        $assessment['pass_marks'] = '101';
    }

    $this->postJson('/api/v1/academic-operations/exams', [
        'name' => 'Term One',
        'code' => 'F2-INVALID',
        'exam_type' => 'term',
        'starts_on' => '2026-09-01',
        'ends_on' => '2026-09-10',
        'assessments' => $case === 'duplicate' ? [$assessment, $assessment] : [$assessment],
    ], [
        ...$context['headers'],
        'X-Academic-Session-ID' => $session,
    ])->assertUnprocessable()->assertJsonValidationErrors([$field]);

    activateTestTenantContext($context);
    expect(DB::table('exams')->count())->toBe(0)
        ->and(DB::table('exam_assessments')->count())->toBe(0);
})->with([
    ['inactive', 'assessments.0.subject_offering_id'],
    ['zero-maximum', 'assessments.0.maximum_marks'],
    ['pass-exceeds', 'assessments.0.pass_marks'],
    ['duplicate', 'assessments.1.subject_offering_id'],
]);

it('rejects inactive offerings in timetable scheduling', function (): void {
    $context = runtimeTenantContext('f2-timetable-inactive');
    $session = f2CreateSession($this, $context);
    $subject = f2CreateSubject($this, $context);
    $offering = $this->postJson(
        '/api/v1/academics/subject-offerings',
        f2OfferingPayload($context, $session, $subject),
        $context['headers'],
    )->assertCreated()->json('data.id');

    activateTestTenantContext($context);
    DB::table('subject_offerings')->where('id', $offering)->update(['status' => 'inactive']);

    $this->postJson('/api/v1/academic-operations/timetable-entries', [
        'academic_section_id' => $context['section_id'],
        'subject_offering_id' => $offering,
        'weekday' => 2,
        'starts_at' => '09:00',
        'ends_at' => '10:00',
    ], [
        ...$context['headers'],
        'X-Academic-Session-ID' => $session,
        'Idempotency-Key' => 'f2-timetable-inactive-offering',
    ])->assertUnprocessable()->assertJsonValidationErrors(['subject_offering_id']);

    activateTestTenantContext($context);
    expect(DB::table('timetable_entries')->count())->toBe(0);
});
