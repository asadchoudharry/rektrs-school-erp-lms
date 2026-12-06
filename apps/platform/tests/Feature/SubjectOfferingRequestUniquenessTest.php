<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('rejects duplicate subject offering tuple in FormRequest before action execution', function (): void {
    $context = runtimeTenantContext('f2-g04-request-duplicate');
    $session = f2CreateSession($this, $context);
    $subject = f2CreateSubject($this, $context);
    $payload = f2OfferingPayload($context, $session, $subject);

    $this->postJson('/api/v1/academics/subject-offerings', $payload, $context['headers'])
        ->assertCreated();

    $this->mock(\App\Domain\Academics\Actions\CreateSubjectOffering::class)
        ->shouldNotReceive('handle');

    $this->postJson('/api/v1/academics/subject-offerings', $payload, $context['headers'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['subject_id']);

    activateTestTenantContext($context);
    expect(DB::table('subject_offerings')
        ->where('academic_session_id', $session)
        ->where('academic_section_id', $context['section_id'])
        ->where('subject_id', $subject)
        ->count())->toBe(1);
});

it('permits the same subject for a different section tuple', function (): void {
    $context = runtimeTenantContext('f2-g04-distinct-section');
    $session = f2CreateSession($this, $context);
    $subject = f2CreateSubject($this, $context);
    $payload = f2OfferingPayload($context, $session, $subject);
    $this->postJson('/api/v1/academics/subject-offerings', $payload, $context['headers'])->assertCreated();

    activateTestTenantContext($context);
    $section = DB::table('academic_sections')->where('id', $context['section_id'])->first();
    $otherSectionId = (string) \Illuminate\Support\Str::uuid7();
    DB::table('academic_sections')->insert([
        'id' => $otherSectionId,
        'tenant_id' => $context['tenant_id'],
        'campus_id' => $context['campus_id'],
        'academic_class_id' => $section->academic_class_id,
        'code' => 'F2-OTHER',
        'name' => 'Other section',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $payload['academic_section_id'] = $otherSectionId;
    $this->postJson('/api/v1/academics/subject-offerings', $payload, $context['headers'])->assertCreated();
});
