<?php

use App\Domain\ControlPlane\Models\Plan;
use App\Support\Tenancy\PostgresTenantScope;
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


it('converts only a reviewed application into one fresh onboarding school with no learner or family rows', function (): void {
    $application = $this->postJson('/api/v1/public/school-applications', publicSchoolSignupInput(), [
        'Idempotency-Key' => 'synthetic-reviewed-school-creation-001',
    ])->assertCreated();
    $id = $application->json('data.id');
    $actor = User::query()->create([
        'name' => 'Synthetic Reviewed School Operator',
        'email' => 'reviewed-school-operator@example.test',
        'password' => 'not-used-in-test',
        'platform_role' => 'platform_super_admin',
        'status' => 'active',
        'email_verified_at' => now(),
        'platform_mfa_verified_at' => now(),
    ]);
    Plan::query()->create([
        'code' => 'school-intake-trial',
        'name' => 'Synthetic Trial Plan',
        'billing_intervals' => [],
        'features' => [],
        'limits' => [],
        'is_active' => true,
    ]);
    $input = [
        'plan_code' => 'school-intake-trial',
        'slug' => 'synthetic-reviewed-school',
        'data_region' => 'pk-south',
        'currency' => 'PKR',
        'locale' => 'en-PK',
        'timezone' => 'Asia/Karachi',
        'campus_code' => 'MAIN',
        'review_acknowledged' => true,
    ];

    $this->postJson('/api/v1/platform/school-applications/'.$id.'/provision', $input)
        ->assertUnauthorized();
    Sanctum::actingAs($actor, ['platform:operator']);
    $this->postJson('/api/v1/platform/school-applications/'.$id.'/provision', $input)
        ->assertUnprocessable()->assertJsonValidationErrorFor('application');
    $this->patchJson('/api/v1/platform/school-applications/'.$id.'/review', [
        'status' => 'under_review',
    ])->assertOk();

    $created = $this->postJson('/api/v1/platform/school-applications/'.$id.'/provision', $input)
        ->assertCreated()->assertJsonPath('data.status', 'provisioned')
        ->assertJsonPath('data.replayed', false);
    $tenantId = $created->json('data.tenant_id');
    expect($tenantId)->toBeString();
    $this->assertDatabaseCount('tenants', 1);
    $this->assertDatabaseCount('school_signup_requests', 1);
    expect(DB::table('school_signup_requests')->where('id', $id)->value('provisioned_tenant_id'))->toBe($tenantId);
    expect(DB::table('tenants')->where('id', $tenantId)->value('status'))->toBe('onboarding');

    $this->postJson('/api/v1/platform/school-applications/'.$id.'/provision', $input)
        ->assertOk()->assertJsonPath('data.tenant_id', $tenantId)
        ->assertJsonPath('data.replayed', true);
    $this->postJson('/api/v1/platform/school-applications/'.$id.'/provision', [
        ...$input, 'plan_code' => 'other-plan',
    ])->assertUnprocessable();
    $this->assertDatabaseCount('tenants', 1);

    app(PostgresTenantScope::class)->activate($tenantId);
    try {
        foreach (['students', 'guardians', 'households', 'enrollments', 'tenant_import_plans'] as $table) {
            expect(DB::table($table)->count())->toBe(0);
        }
        expect(DB::table('tenant_onboarding_runs')->where('data_setup_mode', 'fresh_start')->count())->toBe(1);
    } finally {
        app(PostgresTenantScope::class)->clear();
    }

    $this->getJson('/api/v1/public/school-applications/'.$id.'/status', [
        'X-Application-Key' => $application->json('data.tracking_key'),
    ])->assertOk()->assertJsonPath('data.status', 'provisioned');
});

it('denies changed or cross-operator conversion replays without disclosing unrelated tenant identity', function (): void {
    $application = $this->postJson('/api/v1/public/school-applications', publicSchoolSignupInput(), [
        'Idempotency-Key' => 'synthetic-reviewed-school-creation-002',
    ])->assertCreated();
    $id = $application->json('data.id');
    Plan::query()->create([
        'code' => 'reviewed-school-trial', 'name' => 'Synthetic Trial Plan',
        'billing_intervals' => [], 'features' => [], 'limits' => [], 'is_active' => true,
    ]);
    $owner = User::query()->create([
        'name' => 'Synthetic Reviewing Operator', 'email' => 'review-operator@example.test',
        'password' => 'not-used-in-test', 'platform_role' => 'platform_super_admin',
        'status' => 'active', 'email_verified_at' => now(), 'platform_mfa_verified_at' => now(),
    ]);
    $other = User::query()->create([
        'name' => 'Synthetic Second Operator', 'email' => 'other-review-operator@example.test',
        'password' => 'not-used-in-test', 'platform_role' => 'platform_super_admin',
        'status' => 'active', 'email_verified_at' => now(), 'platform_mfa_verified_at' => now(),
    ]);
    $input = [
        'plan_code' => 'reviewed-school-trial', 'slug' => 'reviewed-unique-school',
        'data_region' => 'pk-south', 'currency' => 'PKR', 'locale' => 'en-PK',
        'timezone' => 'Asia/Karachi', 'campus_code' => 'MAIN', 'review_acknowledged' => true,
    ];
    Sanctum::actingAs($owner, ['platform:operator']);
    $this->patchJson('/api/v1/platform/school-applications/'.$id.'/review', [
        'status' => 'under_review',
    ])->assertOk();

    $this->postJson('/api/v1/platform/school-applications/'.$id.'/provision', [
        ...$input, 'review_acknowledged' => false,
    ])->assertUnprocessable();
    $this->postJson('/api/v1/platform/school-applications/'.$id.'/provision', $input)->assertCreated();
    $this->postJson('/api/v1/platform/school-applications/'.$id.'/provision', [
        ...$input, 'slug' => 'changed-reviewed-school',
    ])->assertUnprocessable()->assertJsonValidationErrorFor('application');

    Sanctum::actingAs($other, ['platform:operator']);
    $this->postJson('/api/v1/platform/school-applications/'.$id.'/provision', $input)
        ->assertUnprocessable()->assertJsonValidationErrorFor('application');
    $this->assertDatabaseCount('tenants', 1);
    expect(DB::table('school_signup_requests')->where('id', $id)->value('status'))->toBe('provisioned');
});
