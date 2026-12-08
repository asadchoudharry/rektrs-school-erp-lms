<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('isolates populated timetable and exam read models across authenticated tenants', function (): void {
    $first = runtimeTenantContext('f2-isolation-first');
    $session = f2CreateSession($this, $first);
    $subject = f2CreateSubject($this, $first);
    $headers = [...$first['headers'], 'X-Academic-Session-ID' => $session];
    $offering = $this->postJson('/api/v1/academics/subject-offerings', f2OfferingPayload($first, $session, $subject), $headers)
        ->assertCreated()->json('data.id');

    $this->postJson('/api/v1/academic-operations/timetable-entries', [
        'academic_section_id' => $first['section_id'],
        'subject_offering_id' => $offering,
        'weekday' => 2,
        'starts_at' => '09:00',
        'ends_at' => '10:00',
    ], [...$headers, 'Idempotency-Key' => 'f2-isolation-period-001'])->assertCreated();

    $this->postJson('/api/v1/academic-operations/exams', [
        'name' => 'Private term',
        'code' => 'F2-ISOLATION',
        'exam_type' => 'term',
        'starts_on' => '2026-09-01',
        'ends_on' => '2026-09-10',
        'assessments' => [[
            'academic_section_id' => $first['section_id'],
            'subject_offering_id' => $offering,
            'title' => 'Private assessment',
            'maximum_marks' => '100',
            'pass_marks' => '40',
        ]],
    ], $headers)->assertCreated();

    $this->getJson('/api/v1/academic-operations/timetable', $headers)
        ->assertOk()->assertJsonCount(1, 'data.attributes.entries')
        ->assertJsonPath('data.attributes.offerings.0.id', $offering);
    $assessment = $this->getJson('/api/v1/academic-operations/exam-workspace', $headers)
        ->assertOk()->assertJsonCount(1, 'data.attributes.assessments')
        ->json('data.attributes.assessments.0.id');

    $second = runtimeTenantContext('f2-isolation-second');
    $secondSession = f2CreateSession($this, $second);
    $secondHeaders = [...$second['headers'], 'X-Academic-Session-ID' => $secondSession];

    $this->getJson('/api/v1/academic-operations/timetable', $secondHeaders)
        ->assertOk()->assertJsonCount(0, 'data.attributes.entries')
        ->assertJsonCount(0, 'data.attributes.offerings')->assertJsonPath('meta.total', 0);
    $this->getJson('/api/v1/academic-operations/exam-workspace', $secondHeaders)
        ->assertOk()->assertJsonCount(0, 'data.attributes.exams')
        ->assertJsonCount(0, 'data.attributes.assessments')
        ->assertJsonCount(0, 'data.attributes.roster')->assertJsonPath('meta.total', 0);
    $this->getJson('/api/v1/academic-operations/exam-workspace?assessment_id='.$assessment, $secondHeaders)
        ->assertNotFound();
    $this->getJson('/api/v1/academics/subject-offerings?academic_session_id='.$session, $secondHeaders)
        ->assertOk()->assertJsonCount(0, 'data');

    $this->getJson('/api/v1/academic-operations/timetable', $headers)->assertForbidden();
    $this->getJson('/api/v1/academic-operations/exam-workspace', $headers)->assertForbidden();
});
