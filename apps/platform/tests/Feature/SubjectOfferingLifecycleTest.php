<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('updates an offering in the active session', function (): void {
    $context = runtimeTenantContext('f2-offering-update');
    $session = f2CreateSession($this, $context);
    $subject = f2CreateSubject($this, $context);
    $id = $this->postJson('/api/v1/academics/subject-offerings', f2OfferingPayload($context, $session, $subject), $context['headers'])->assertCreated()->json('data.id');
    $this->patchJson("/api/v1/academics/subject-offerings/{$id}", ['credits' => 4, 'status' => 'inactive'], [...$context['headers'], 'X-Academic-Session-ID' => $session])->assertOk()->assertJsonPath('data.attributes.status', 'inactive');
});

it('deletes an unused offering and protects unknown IDs', function (): void {
    $context = runtimeTenantContext('f2-offering-delete');
    $session = f2CreateSession($this, $context);
    $subject = f2CreateSubject($this, $context);
    $id = $this->postJson('/api/v1/academics/subject-offerings', f2OfferingPayload($context, $session, $subject), $context['headers'])->assertCreated()->json('data.id');
    $headers = [...$context['headers'], 'X-Academic-Session-ID' => $session];
    $this->deleteJson("/api/v1/academics/subject-offerings/{$id}", [], $headers)->assertOk()->assertJsonPath('data.id', $id);
    $this->deleteJson('/api/v1/academics/subject-offerings/'.Str::uuid7(), [], $headers)->assertNotFound();
});

it('rejects offering update and deletion outside active session', function (): void {
    $context = runtimeTenantContext('f2-offering-session-scope');
    $session = f2CreateSession($this, $context);
    $subject = f2CreateSubject($this, $context);
    $id = $this->postJson('/api/v1/academics/subject-offerings', f2OfferingPayload($context, $session, $subject), $context['headers'])->assertCreated()->json('data.id');
    $next = $this->postJson('/api/v1/academics/sessions', ['code' => '2027-28', 'name' => 'Next', 'starts_on' => '2027-08-01', 'ends_on' => '2028-06-30', 'status' => 'planning', 'is_current' => false], $context['headers'])->assertCreated()->json('data.id');
    $headers = [...$context['headers'], 'X-Academic-Session-ID' => $next];
    $this->patchJson("/api/v1/academics/subject-offerings/{$id}", ['status' => 'inactive'], $headers)->assertUnprocessable();
    $this->deleteJson("/api/v1/academics/subject-offerings/{$id}", [], $headers)->assertUnprocessable();
});

it('blocks deleting an offering linked to an LMS course and audits the preserved link', function (): void {
    $context = runtimeTenantContext('f2-offering-lms-link');
    $session = f2CreateSession($this, $context);
    $subject = f2CreateSubject($this, $context);
    $offering = $this->postJson(
        '/api/v1/academics/subject-offerings',
        f2OfferingPayload($context, $session, $subject),
        $context['headers'],
    )->assertCreated()->json('data.id');

    activateTestTenantContext($context);
    $courseId = (string) Str::uuid7();
    DB::table('lms_courses')->insert([
        'id' => $courseId,
        'tenant_id' => $context['tenant_id'],
        'institution_id' => $context['institution_id'],
        'campus_id' => $context['campus_id'],
        'academic_session_id' => $session,
        'subject_offering_id' => $offering,
        'code' => 'F2-LMS',
        'title' => 'Linked LMS course',
        'version' => 1,
        'status' => 'published',
        'completion_policy' => json_encode([], JSON_THROW_ON_ERROR),
        'standards' => json_encode([], JSON_THROW_ON_ERROR),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->deleteJson(
        "/api/v1/academics/subject-offerings/{$offering}",
        [],
        [...$context['headers'], 'X-Academic-Session-ID' => $session],
    )->assertUnprocessable()->assertJsonValidationErrors(['subject_offering_id']);

    activateTestTenantContext($context);

    $this->assertDatabaseHas('lms_courses', [
        'id' => $courseId,
        'subject_offering_id' => $offering,
    ]);
    $this->assertDatabaseHas('subject_offerings', [
        'id' => $offering,
        'tenant_id' => $context['tenant_id'],
    ]);
    $this->assertDatabaseHas('audit_events', [
        'tenant_id' => $context['tenant_id'],
        'action' => 'academics.subject_offering.delete_blocked_lms_courses',
        'aggregate_id' => $offering,
    ]);
});

it('creates multiple assessments from separately selected offerings in one exam', function (): void {
    $context = runtimeTenantContext('f2-multi-assessment');
    $session = f2CreateSession($this, $context);
    $math = f2CreateSubject($this, $context, 'MATH');
    $science = f2CreateSubject($this, $context, 'SCI');
    $mathOffering = $this->postJson('/api/v1/academics/subject-offerings', f2OfferingPayload($context, $session, $math), $context['headers'])->assertCreated()->json('data.id');
    $scienceOffering = $this->postJson('/api/v1/academics/subject-offerings', f2OfferingPayload($context, $session, $science), $context['headers'])->assertCreated()->json('data.id');
    $response = $this->postJson('/api/v1/academic-operations/exams', [
        'name' => 'Midterm', 'code' => 'MID-1', 'exam_type' => 'term', 'starts_on' => '2026-09-01', 'ends_on' => '2026-09-10',
        'assessments' => [
            ['academic_section_id' => $context['section_id'], 'subject_offering_id' => $mathOffering, 'title' => 'Mathematics', 'maximum_marks' => '100', 'pass_marks' => '40'],
            ['academic_section_id' => $context['section_id'], 'subject_offering_id' => $scienceOffering, 'title' => 'Science', 'maximum_marks' => '100', 'pass_marks' => '40'],
        ],
    ], [...$context['headers'], 'X-Academic-Session-ID' => $session])->assertCreated();
    expect(count($response->json('data.attributes.assessments')))->toBe(2);
    activateTestTenantContext($context);
    expect(DB::table('exams')->count())->toBe(1)->and(DB::table('exam_assessments')->count())->toBe(2);
});
