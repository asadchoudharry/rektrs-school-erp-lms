<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function publicSchoolSignupInput(): array
{
    return [
        'school_name' => 'Synthetic Crescent School',
        'campus_name' => 'Main Campus',
        'city' => 'Rahim Yar Khan',
        'school_level' => 'combined',
        'owner_name' => 'Synthetic School Owner',
        'owner_email' => 'synthetic-owner@example.test',
        'website' => '',
        'privacy_accepted' => true,
    ];
}

it('accepts a new school application without provisioning a tenant or importing students', function (): void {
    $input = publicSchoolSignupInput();
    $created = $this->postJson('/api/v1/public/school-applications', $input, [
        'Idempotency-Key' => 'synthetic-public-school-application-001',
    ])->assertCreated()->assertJsonPath('data.status', 'submitted');
    $id = $created->json('data.id');
    $key = $created->json('data.tracking_key');
    expect($id)->toBeString()->and($key)->toMatch('/^[a-f0-9]{64}$/');

    $this->assertDatabaseCount('school_signup_requests', 1);
    foreach (['tenants', 'institutions', 'campuses', 'students', 'guardians', 'households', 'enrollments', 'tenant_import_plans'] as $table) {
        $this->assertDatabaseCount($table, 0);
    }
    $row = DB::table('school_signup_requests')->first();
    expect($row->owner_email_ciphertext)->not->toContain($input['owner_email'])
        ->and($row->owner_name_ciphertext)->not->toContain($input['owner_name'])
        ->and($row->consent_accepted_at)->not->toBeNull();

    $this->getJson('/api/v1/public/school-applications/'.$id.'/status', [
        'X-Application-Key' => $key,
    ])->assertOk()->assertJsonPath('data.status', 'submitted')
        ->assertJsonMissing(['owner_email' => $input['owner_email']]);

    $this->getJson('/api/v1/public/school-applications/'.$id.'/status', [
        'X-Application-Key' => str_repeat('a', 64),
    ])->assertNotFound();

    $this->getJson('/api/v1/platform/school-applications')->assertUnauthorized();
});

it('serializes exact retry, rejects changed payload and never reissues a tracking secret', function (): void {
    $input = publicSchoolSignupInput();
    $headers = ['Idempotency-Key' => 'synthetic-public-school-application-002'];
    $first = $this->postJson('/api/v1/public/school-applications', $input, $headers)->assertCreated();

    $this->postJson('/api/v1/public/school-applications', $input, $headers)
        ->assertOk()
        ->assertJsonPath('data.id', $first->json('data.id'))
        ->assertJsonPath('data.tracking_key', null);

    $this->postJson('/api/v1/public/school-applications', [
        ...$input, 'owner_email' => 'other-owner@example.test',
    ], $headers)->assertUnprocessable()->assertJsonValidationErrorFor('request_key');

    $this->postJson('/api/v1/public/school-applications', [
        ...$input, 'privacy_accepted' => false,
    ], ['Idempotency-Key' => 'synthetic-public-school-application-003'])
        ->assertUnprocessable()->assertJsonValidationErrorFor('privacy_accepted');

    $this->postJson('/api/v1/public/school-applications', [
        ...$input, 'website' => 'spam',
    ], ['Idempotency-Key' => 'synthetic-public-school-application-004'])
        ->assertUnprocessable();

    $this->assertDatabaseCount('school_signup_requests', 1);
    $this->assertDatabaseCount('tenants', 0);
});

it('keeps school application review limited to MFA-ready platform operators', function (): void {
    $input = publicSchoolSignupInput();
    $created = $this->postJson('/api/v1/public/school-applications', $input, [
        'Idempotency-Key' => 'synthetic-public-school-application-005',
    ])->assertCreated();
    $id = $created->json('data.id');

    $this->patchJson('/api/v1/platform/school-applications/'.$id.'/review', [
        'status' => 'under_review',
    ])->assertUnauthorized();

    $operator = User::query()->create([
        'name' => 'Synthetic Platform Operator',
        'email' => 'synthetic-platform@example.test',
        'password' => 'not-used-in-test',
        'platform_role' => 'platform_super_admin',
        'status' => 'active',
        'email_verified_at' => now(),
        'platform_mfa_verified_at' => now(),
    ]);
    Sanctum::actingAs($operator, ['platform:operator']);

    $this->getJson('/api/v1/platform/school-applications')
        ->assertOk()->assertJsonPath('data.0.owner_email', $input['owner_email']);

    $this->patchJson('/api/v1/platform/school-applications/'.$id.'/review', [
        'status' => 'under_review',
    ])->assertOk()->assertJsonPath('data.status', 'under_review');

    $this->getJson('/api/v1/public/school-applications/'.$id.'/status', [
        'X-Application-Key' => $created->json('data.tracking_key'),
    ])->assertOk()->assertJsonPath('data.status', 'under_review');

    $this->patchJson('/api/v1/platform/school-applications/'.$id.'/review', [
        'status' => 'approved',
    ])->assertUnprocessable();
    $this->assertDatabaseCount('tenants', 0);
});
