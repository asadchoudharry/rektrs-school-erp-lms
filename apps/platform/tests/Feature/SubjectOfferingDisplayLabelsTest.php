<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('returns class and section labels with a subject offering without requiring structure reads', function (): void {
    $context = runtimeTenantContext('f2-offering-display-labels');
    $session = f2CreateSession($this, $context);
    $subject = f2CreateSubject($this, $context);
    $created = $this->postJson(
        '/api/v1/academics/subject-offerings',
        f2OfferingPayload($context, $session, $subject),
        $context['headers'],
    )->assertCreated();

    expect($created->json('data.attributes.class_name'))->toBeString()->not->toBeEmpty()
        ->and($created->json('data.attributes.section_name'))->toBeString()->not->toBeEmpty()
        ->and($created->json('data.attributes.section_code'))->toBeString()->not->toBeEmpty();

    $listed = $this->getJson('/api/v1/academics/subject-offerings?academic_session_id='.$session, $context['headers'])
        ->assertOk();
    expect($listed->json('data.0.attributes.class_name'))->toBe($created->json('data.attributes.class_name'))
        ->and($listed->json('data.0.attributes.section_name'))->toBe($created->json('data.attributes.section_name'));
});
