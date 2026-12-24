<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function f2SubjectPayload(string $code = 'MATH'): array
{
    return [
        'code' => $code,
        'name' => 'Mathematics',
        'subject_type' => 'theory',
        'status' => 'active',
    ];
}

function f2CreateSubject($test, array $context, string $code = 'MATH'): string
{
    return $test->postJson(
        '/api/v1/academics/subjects',
        f2SubjectPayload($code),
        $context['headers'],
    )->assertCreated()->json('data.id');
}

function f2CreateSession($test, array $context): string
{
    return $test->postJson(
        '/api/v1/academics/sessions',
        [
            'code' => '2026-27',
            'name' => 'Academic Year 2026-27',
            'starts_on' => '2026-08-01',
            'ends_on' => '2027-06-30',
            'status' => 'active',
            'is_current' => true,
        ],
        $context['headers'],
    )->assertCreated()->json('data.id');
}

function f2OfferingPayload(array $context, string $sessionId, string $subjectId): array
{
    return [
        'academic_session_id' => $sessionId,
        'academic_section_id' => $context['section_id'],
        'subject_id' => $subjectId,
        'credits' => 3,
    ];
}

it('F2-AT01 starts with an empty subject register', function () {
    $context = runtimeTenantContext('f2-at01');

    $this->getJson('/api/v1/academics/subjects', $context['headers'])
        ->assertOk()->assertJsonCount(0, 'data');
});

it('F2-AT02 creates a tenant-owned subject', function () {
    $context = runtimeTenantContext('f2-at02');
    $subjectId = f2CreateSubject($this, $context);

    activateTestTenantContext($context);

    $this->assertDatabaseHas('subjects', [
        'id' => $subjectId,
        'tenant_id' => $context['tenant_id'],
        'institution_id' => $context['institution_id'],
        'code' => 'MATH',
    ]);

    $this->assertDatabaseHas('audit_events', [
        'tenant_id' => $context['tenant_id'],
        'action' => 'academics.subject.created',
        'aggregate_id' => $subjectId,
    ]);
});

it('F2-AT03 reads the newly created subject', function () {
    $context = runtimeTenantContext('f2-at03');
    $subjectId = f2CreateSubject($this, $context);

    $this->getJson('/api/v1/academics/subjects', $context['headers'])
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $subjectId);
});

it('F2-AT04 rejects invalid subject input', function () {
    $context = runtimeTenantContext('f2-at04');

    $this->postJson('/api/v1/academics/subjects', ['code' => 'MATH'], $context['headers'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name']);
});

it('F2-AT05 prevents duplicate subject codes', function () {
    $context = runtimeTenantContext('f2-at05');

    f2CreateSubject($this, $context);

    $this->postJson('/api/v1/academics/subjects', f2SubjectPayload('math'), $context['headers'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['code']);

    activateTestTenantContext($context);

    $this->assertDatabaseCount('subjects', 1);
});

it('F2-AT06 rejects unauthorized subject creation', function () {
    $context = runtimeTenantContext('f2-at06');

    activateTestTenantContext($context);

    DB::table('tenant_memberships')
        ->where('tenant_id', $context['tenant_id'])
        ->where('user_id', $context['actor']->getKey())
        ->update([
            'permissions' => json_encode(['academics.structure.read'], JSON_THROW_ON_ERROR),
        ]);

    $this->postJson('/api/v1/academics/subjects', f2SubjectPayload(), $context['headers'])
        ->assertForbidden();
});

it('F2-AT07 isolates subjects between tenants', function () {
    $first = runtimeTenantContext('f2-at07-first');
    f2CreateSubject($this, $first);

    $second = runtimeTenantContext('f2-at07-second');

    $this->getJson('/api/v1/academics/subjects', $second['headers'])
        ->assertOk()->assertJsonCount(0, 'data');
});

it('F2-AT08 creates a scoped subject offering', function () {
    $context = runtimeTenantContext('f2-at08');
    $sessionId = f2CreateSession($this, $context);
    $subjectId = f2CreateSubject($this, $context);

    $response = $this->postJson(
        '/api/v1/academics/subject-offerings',
        f2OfferingPayload($context, $sessionId, $subjectId),
        $context['headers'],
    )->assertCreated();

    activateTestTenantContext($context);

    $this->assertDatabaseHas('subject_offerings', [
        'id' => $response->json('data.id'),
        'tenant_id' => $context['tenant_id'],
        'academic_session_id' => $sessionId,
        'academic_section_id' => $context['section_id'],
        'subject_id' => $subjectId,
    ]);

    $this->assertDatabaseHas('audit_events', [
        'action' => 'academics.subject_offering.created',
        'aggregate_id' => $response->json('data.id'),
    ]);
});

it('F2-AT09 rejects a nonexistent subject', function () {
    $context = runtimeTenantContext('f2-at09');
    $sessionId = f2CreateSession($this, $context);

    $this->postJson(
        '/api/v1/academics/subject-offerings',
        f2OfferingPayload($context, $sessionId, (string) Str::uuid7()),
        $context['headers'],
    )->assertUnprocessable()
        ->assertJsonValidationErrors(['subject_id']);
});

it('F2-AT10 rejects a foreign tenant subject', function () {
    $first = runtimeTenantContext('f2-at10-first');
    $foreignSubject = f2CreateSubject($this, $first);

    $second = runtimeTenantContext('f2-at10-second');
    $sessionId = f2CreateSession($this, $second);

    $this->postJson(
        '/api/v1/academics/subject-offerings',
        f2OfferingPayload($second, $sessionId, $foreignSubject),
        $second['headers'],
    )->assertUnprocessable()
        ->assertJsonValidationErrors(['subject_id']);
});

it('F2-AT11 rejects an invalid section reference', function () {
    $context = runtimeTenantContext('f2-at11');
    $sessionId = f2CreateSession($this, $context);
    $subjectId = f2CreateSubject($this, $context);

    $payload = f2OfferingPayload($context, $sessionId, $subjectId);
    $payload['academic_section_id'] = (string) Str::uuid7();

    $this->postJson('/api/v1/academics/subject-offerings', $payload, $context['headers'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['academic_section_id']);
});

it('F2-AT12 prevents duplicate offerings', function () {
    $context = runtimeTenantContext('f2-at12');
    $sessionId = f2CreateSession($this, $context);
    $subjectId = f2CreateSubject($this, $context);

    $payload = f2OfferingPayload($context, $sessionId, $subjectId);

    $this->postJson('/api/v1/academics/subject-offerings', $payload, $context['headers'])
        ->assertCreated();

    $this->postJson('/api/v1/academics/subject-offerings', $payload, $context['headers'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['subject_id']);

    activateTestTenantContext($context);

    $this->assertDatabaseCount('subject_offerings', 1);
});

it('F2-AT13 reads only matching subject offerings', function () {
    $context = runtimeTenantContext('f2-at13');
    $sessionId = f2CreateSession($this, $context);
    $subjectId = f2CreateSubject($this, $context);

    $created = $this->postJson(
        '/api/v1/academics/subject-offerings',
        f2OfferingPayload($context, $sessionId, $subjectId),
        $context['headers'],
    )->assertCreated();

    $query = http_build_query([
        'academic_session_id' => $sessionId,
        'academic_section_id' => $context['section_id'],
    ]);

    $this->getJson('/api/v1/academics/subject-offerings?'.$query, $context['headers'])
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $created->json('data.id'));

    $other = runtimeTenantContext('f2-at13-other');

    $this->getJson('/api/v1/academics/subject-offerings', $other['headers'])
        ->assertOk()->assertJsonCount(0, 'data');
});
