<?php

use App\Jobs\ProvisionSelfServiceSchool;
use App\Mail\SchoolOwnerClaimMail;
use App\Models\User;
use Database\Seeders\SelfServicePlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

it('keeps self service disabled by default', function (): void {
    config(['onboarding.self_service' => false]);
    $this->getJson('/api/v1/public/plans')->assertNotFound();
    $this->postJson('/api/v1/public/self-service-signup')->assertNotFound();
});

it('provisions, emails, claims and activates without an operator', function (): void {
    config(['onboarding.self_service' => true, 'onboarding.claim_origin' => 'https://school.example.test']);
    $this->seed(SelfServicePlanSeeder::class);
    Queue::fake();
    Mail::fake();
    $this->getJson('/api/v1/public/plans')->assertOk()->assertJsonPath('data.0.code', 'school-starter');
    $headers = ['Idempotency-Key' => 'self-service-test-123456'];
    $payload = ['school_name' => 'Synthetic School', 'campus_name' => 'Main Campus',
        'owner_email' => 'owner@example.test', 'plan_code' => 'school-starter', 'privacy_accepted' => true];
    $this->postJson('/api/v1/public/self-service-signup', [...$payload, 'plan_code' => 'unknown'], $headers)->assertUnprocessable();
    $response = $this->postJson('/api/v1/public/self-service-signup', $payload, $headers)->assertAccepted();
    expect(array_keys($response->json('data')))->toBe(['id', 'status']);
    $id = $response->json('data.id');
    Queue::assertPushed(ProvisionSelfServiceSchool::class, fn ($job) => $job->requestId === $id);
    app()->call([new ProvisionSelfServiceSchool($id), 'handle']);
    app()->call([new ProvisionSelfServiceSchool($id), 'handle']);
    Mail::assertSent(SchoolOwnerClaimMail::class, 1);
    $mail = Mail::sent(SchoolOwnerClaimMail::class)->first();
    expect($mail->hasTo($payload['owner_email']))->toBeTrue();
    parse_str(parse_url($mail->claimUrl, PHP_URL_FRAGMENT), $claim);
    $password = 'Violet!Orbit-5729';
    $this->postJson('/api/v1/auth/fresh-school-owner/claim', [
        ...$claim, 'email' => $payload['owner_email'], 'name' => 'Synthetic Owner', 'password' => $password,
    ])->assertSuccessful();
    $session = $this->postJson('/api/v1/auth/fresh-school-owner/setup-session', [
        'tenant_id' => $claim['tenant_id'], 'email' => $payload['owner_email'], 'password' => $password,
    ])->assertCreated();
    $this->postJson('/api/v1/auth/fresh-school-owner/academic-setup', [
        'session' => ['code' => '2026-27', 'name' => 'Academic Year', 'starts_on' => '2026-08-01', 'ends_on' => '2027-07-31'],
        'program' => ['code' => 'PRIMARY', 'name' => 'Primary School'],
        'classes' => [['code' => 'G1', 'name' => 'Grade One', 'sections' => [['code' => 'A', 'name' => 'Section A']]]],
    ], ['Authorization' => 'Bearer '.$session->json('data.token'), 'X-Onboarding-Tenant-ID' => $claim['tenant_id']])->assertCreated();
    $this->assertDatabaseHas('tenants', ['id' => $claim['tenant_id'], 'status' => 'active']);
    $this->assertDatabaseCount('tenants', 1);
    $system = User::query()->where('platform_role', 'platform_system')->firstOrFail();
    expect(Gate::forUser($system)->allows('platform.tenants.create'))->toBeFalse();
    expect(Gate::forUser($system)->allows('platform.onboarding.approve'))->toBeFalse();
    app(\App\Support\Tenancy\PostgresTenantScope::class)->activate($claim['tenant_id']);
    $this->assertDatabaseHas('tenant_memberships', ['tenant_id' => $claim['tenant_id'], 'role_key' => 'tenant_owner', 'status' => 'pending_mfa']);
    $this->assertDatabaseHas('tenant_activation_requests', ['tenant_id' => $claim['tenant_id'], 'status' => 'approved']);
    $this->assertDatabaseCount('students', 0);
    app(\App\Support\Tenancy\PostgresTenantScope::class)->clear();
});
