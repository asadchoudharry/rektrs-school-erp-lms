<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('rejects nonexistent timetable offering and section references with 422', function (string $field): void {
    $context = runtimeTenantContext('f2-timetable-'.$field);
    $session = f2CreateSession($this, $context);
    $payload = [
        'academic_section_id' => $context['section_id'],
        'weekday' => 2,
        'starts_at' => '09:00',
        'ends_at' => '10:00',
        $field => (string) Str::uuid7(),
    ];

    $this->postJson('/api/v1/academic-operations/timetable-entries', $payload, [
        ...$context['headers'],
        'X-Academic-Session-ID' => $session,
        'Idempotency-Key' => 'f2-timetable-invalid-'.$field,
    ])->assertUnprocessable()->assertJsonValidationErrors([$field]);
})->with(['academic_section_id', 'subject_offering_id']);
