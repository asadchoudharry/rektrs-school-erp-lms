<?php

use App\Domain\Onboarding\Support\SelfServiceIntakeScope;
use App\Mail\SchoolOwnerClaimMail;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;

uses(RefreshDatabase::class);

it('defines a symmetric forced-RLS delete policy for self-service intake', function (): void {
    $policies = DB::table('pg_policies')
        ->where('schemaname', DB::getDatabaseName())
        ->where('tablename', 'self_service_onboarding_requests')
        ->pluck('cmd', 'policyname');
    expect($policies->get('self_service_intake_scope'))->toBe('ALL')
        ->and($policies->get('self_service_intake_delete'))->toBe('DELETE');
});

it('rate limits signup by source IP and recipient without provisioning duplicates', function (): void {
    config([
        'onboarding.self_service' => true,
        'mail.default' => 'smtp',
        'mail.mailers.smtp.transport' => 'smtp',
        'mail.mailers.smtp.host' => 'smtp.example.org',
        'mail.mailers.smtp.port' => 587,
        'mail.from.address' => 'noreply@school.example.org',
    ]);
    $this->seed(DatabaseSeeder::class);
    Queue::fake();
    RateLimiter::for('self-service-signup', fn ($request) => Limit::perMinute(1)->by('self-service-test-'.$request->ip()));
    $payload = [
        'school_name' => 'Synthetic School', 'campus_name' => 'Main Campus',
        'owner_email' => 'owner@example.com', 'plan_code' => 'school-starter', 'privacy_accepted' => true,
    ];
    $this->postJson('/api/v1/public/self-service-signup', $payload, ['Idempotency-Key' => 'rate-limit-test-123456'])->assertAccepted();
    $this->postJson('/api/v1/public/self-service-signup', [...$payload, 'owner_email' => 'other@example.com'], ['Idempotency-Key' => 'rate-limit-test-654321'])->assertTooManyRequests();
    $this->assertDatabaseCount('tenants', 0);
});

it('rejects signup when the mail transport is unavailable', function (): void {
    config(['onboarding.self_service' => true, 'mail.default' => 'array']);
    $this->postJson('/api/v1/public/self-service-signup', [
        'school_name' => 'Synthetic School', 'campus_name' => 'Main Campus',
        'owner_email' => 'owner@example.com', 'plan_code' => 'school-starter', 'privacy_accepted' => true,
    ], ['Idempotency-Key' => 'mail-guard-test-123456'])->assertStatus(503);
    $this->assertDatabaseCount('tenants', 0);
});

it('keeps self service disabled by default', function (): void {
    config(['onboarding.self_service' => false]);
    $this->getJson('/api/v1/public/plans')->assertNotFound();
    $this->postJson('/api/v1/public/self-service-signup')->assertNotFound();
});

it('provisions, emails, claims and activates without an operator', function (): void {
    config(['onboarding.self_service' => true, 'onboarding.claim_origin' => 'https://school.example.com']);
    $this->seed(DatabaseSeeder::class);
    config(['queue.default' => 'sync']);
    Mail::fake();
    $this->getJson('/api/v1/public/plans')->assertOk()->assertJsonPath('data.0.code', 'school-starter');
    $this->assertDatabaseCount('tenants', 0);
    $headers = ['Idempotency-Key' => 'self-service-test-123456'];
    $payload = [
        'school_name' => 'Synthetic School', 'campus_name' => 'Main Campus',
        'owner_email' => 'owner@example.com', 'plan_code' => 'school-starter', 'privacy_accepted' => true,
    ];
    $this->postJson('/api/v1/public/self-service-signup', [...$payload, 'plan_code' => 'unknown'], $headers)->assertUnprocessable();
    $response = $this->postJson('/api/v1/public/self-service-signup', $payload, $headers)->assertAccepted();
    expect(array_keys($response->json('data')))->toBe(['id', 'status']);
    $id = $response->json('data.id');
    $this->postJson('/api/v1/public/self-service-signup', $payload, $headers)->assertAccepted()->assertJsonPath('data.id', $id);
    expect(DB::table('self_service_onboarding_requests')->where('id', $id)->exists())->toBeFalse();
    SelfServiceIntakeScope::run('request_id', $id, function () use ($id): void {
        expect(DB::table('self_service_onboarding_requests')->where('id', $id)->exists())->toBeTrue();
    });
    expect(DB::table('self_service_onboarding_requests')->where('id', $id)->exists())->toBeFalse();
    Mail::assertSent(SchoolOwnerClaimMail::class, 1);
    $mail = Mail::sent(SchoolOwnerClaimMail::class)->first();
    expect($mail->hasTo($payload['owner_email']))->toBeTrue();
    parse_str(parse_url($mail->claimUrl, PHP_URL_FRAGMENT), $claim);
    $password = 'Placeholder-Test-Only!123';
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
    ], ['Authorization' => 'Bearer '.$session->json('data.token'), 'X-Onboarding-Tenant-ID' => $claim['tenant_id']])->assertCreated()->assertJsonPath('data.tenant_status', 'active');
    $this->assertDatabaseHas('tenants', ['id' => $claim['tenant_id'], 'status' => 'active']);
    $this->assertDatabaseCount('tenants', 1);
    $system = User::query()->where('platform_role', 'platform_system')->firstOrFail();
    expect(Gate::forUser($system)->allows('platform.tenants.create'))->toBeFalse();
    expect(Gate::forUser($system)->allows('platform.onboarding.approve'))->toBeFalse();
    app(PostgresTenantScope::class)->activate($claim['tenant_id']);
    $this->assertDatabaseHas('tenant_memberships', ['tenant_id' => $claim['tenant_id'], 'role_key' => 'tenant_owner', 'status' => 'pending_mfa']);
    $this->assertDatabaseHas('tenant_activation_requests', ['tenant_id' => $claim['tenant_id'], 'status' => 'approved']);
    $this->assertDatabaseCount('students', 0);
    $this->assertDatabaseCount('households', 0);
    $this->assertDatabaseCount('guardians', 0);
    app(PostgresTenantScope::class)->clear();
});
