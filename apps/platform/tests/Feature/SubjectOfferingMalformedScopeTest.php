<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('returns field-specific 422 for malformed offering scope without querying invalid UUIDs', function (string $field, mixed $value): void {
    $context = runtimeTenantContext('f2-malformed-offering-scope');
    $session = f2CreateSession($this, $context);
    $subject = f2CreateSubject($this, $context);
    $payload = f2OfferingPayload($context, $session, $subject);
    $payload[$field] = $value;

    $this->postJson('/api/v1/academics/subject-offerings', $payload, $context['headers'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);

    activateTestTenantContext($context);
    expect(DB::table('subject_offerings')->count())->toBe(0);
})->with([
    ['academic_session_id', 'invalid-uuid'],
    ['academic_section_id', 'invalid-uuid'],
    ['academic_session_id', ['invalid']],
    ['academic_section_id', ['invalid']],
]);
