<?php

use App\Domain\Onboarding\Support\SelfServiceIntakeScope;
use App\Jobs\ProvisionSelfServiceSchool;
use App\Mail\SchoolOwnerClaimMail;
use App\Support\Tenancy\PostgresTenantScope;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

uses(DatabaseMigrations::class);

it('processes actual self-service provisioning through a Redis worker', function (): void {
    $queue = 'onboarding-acceptance-'.Str::uuid7();
    config([
        'onboarding.self_service' => true,
        'onboarding.claim_origin' => 'https://school.example.com',
        'queue.default' => 'redis',
        'queue.connections.redis.queue' => $queue,
        'mail.default' => 'smtp',
        'mail.mailers.smtp.transport' => 'smtp',
        'mail.mailers.smtp.host' => 'smtp.example.org',
        'mail.mailers.smtp.port' => 587,
        'mail.from.address' => 'noreply@school.example.org',
    ]);
    $this->seed(DatabaseSeeder::class);
    Mail::fake();

    $response = $this->postJson('/api/v1/public/self-service-signup', [
        'school_name' => 'Worker Acceptance School',
        'campus_name' => 'Main Campus',
        'owner_email' => 'worker-acceptance@example.com',
        'plan_code' => 'school-starter',
        'privacy_accepted' => true,
    ], ['Idempotency-Key' => 'worker-acceptance-'.Str::uuid7()])->assertAccepted();
    $id = $response->json('data.id');
    expect(Queue::connection('redis')->size($queue))->toBe(1);
    $this->assertDatabaseCount('tenants', 0);
    Mail::assertNothingSent();

    try {
        expect(Artisan::call('queue:work', [
            'connection' => 'redis',
            '--queue' => $queue,
            '--once' => true,
            '--stop-when-empty' => true,
        ]))->toBe(0);
        expect(Queue::connection('redis')->size($queue))->toBe(0);
        $tenantId = SelfServiceIntakeScope::run('request_id', $id, function () use ($id): string {
            $row = DB::table('self_service_onboarding_requests')->where('id', $id)->firstOrFail();
            expect($row->emailed_at)->not->toBeNull()
                ->and($row->claim_ciphertext)->toBeNull()
                ->and($row->provisioned_tenant_id)->not->toBeNull();

            return (string) $row->provisioned_tenant_id;
        });
        $this->assertDatabaseHas('tenants', ['id' => $tenantId, 'status' => 'onboarding']);
        $this->assertDatabaseCount('tenants', 1);
        Mail::assertSent(SchoolOwnerClaimMail::class, 1);
    } finally {
        Artisan::call('queue:clear', ['connection' => 'redis', '--queue' => $queue, '--force' => true]);
    }
});

it('dispatches provisioning and activates a claimed school without operator actions or external mail', function (): void {
    config([
        'onboarding.self_service' => true,
        'onboarding.claim_origin' => 'https://school.example.com',
        'mail.default' => 'smtp',
        'mail.mailers.smtp.transport' => 'smtp',
        'mail.mailers.smtp.host' => 'smtp.example.com',
        'mail.mailers.smtp.port' => 587,
        'mail.mailers.smtp.username' => null,
        'mail.mailers.smtp.password' => null,
        'mail.from.address' => 'noreply@school.example.org',
    ]);
    // A synthetic configuration exercises the production guard. Neither
    // the mail transport nor the queue sends anything outside this test.
    $this->seed(DatabaseSeeder::class);
    Queue::fake();
    Mail::fake();

    $recipient = 'claim-acceptance@example.com';
    $response = $this->postJson('/api/v1/public/self-service-signup', [
        'school_name' => 'Claim Acceptance School',
        'campus_name' => 'Main Campus',
        'owner_email' => $recipient,
        'plan_code' => 'school-starter',
        'privacy_accepted' => true,
    ], ['Idempotency-Key' => 'claim-acceptance-'.Str::uuid7()])->assertAccepted();
    $id = $response->json('data.id');
    Queue::assertPushed(ProvisionSelfServiceSchool::class, 1);
    Queue::assertPushed(ProvisionSelfServiceSchool::class, fn (ProvisionSelfServiceSchool $job): bool => $job->requestId === $id);
    $this->assertDatabaseCount('tenants', 0);
    Mail::assertNothingSent();

    $job = Queue::pushed(ProvisionSelfServiceSchool::class)->first();
    app()->call([$job, 'handle']);
    app()->call([$job, 'handle']);

    Mail::assertSent(SchoolOwnerClaimMail::class, 1);
    $mail = Mail::sent(SchoolOwnerClaimMail::class)->first();
    expect($mail->hasTo($recipient))->toBeTrue()
        ->and(parse_url($mail->claimUrl, PHP_URL_SCHEME))->toBe('https')
        ->and(parse_url($mail->claimUrl, PHP_URL_PATH))->toBe('/school-owner/onboarding');
    parse_str((string) parse_url($mail->claimUrl, PHP_URL_FRAGMENT), $claim);
    $tenantId = SelfServiceIntakeScope::run('request_id', $id, function () use ($id): string {
        $row = DB::table('self_service_onboarding_requests')->where('id', $id)->firstOrFail();
        expect($row->emailed_at)->not->toBeNull()
            ->and($row->claim_ciphertext)->toBeNull();

        return (string) $row->provisioned_tenant_id;
    });
    expect($claim['tenant_id'])->toBe($tenantId);
    $this->assertDatabaseHas('tenants', ['id' => $tenantId, 'status' => 'onboarding']);
    $password = 'Placeholder-Test-Only!123';
    $this->postJson('/api/v1/auth/fresh-school-owner/claim', [
        ...$claim, 'email' => $recipient, 'name' => 'Synthetic Owner', 'password' => $password,
    ])->assertSuccessful();
    $this->assertDatabaseHas('tenants', ['id' => $tenantId, 'status' => 'onboarding']);
    $session = $this->postJson('/api/v1/auth/fresh-school-owner/setup-session', [
        'tenant_id' => $tenantId, 'email' => $recipient, 'password' => $password,
    ])->assertCreated();
    $this->postJson('/api/v1/auth/fresh-school-owner/academic-setup', [
        'session' => ['code' => '2026-27', 'name' => 'Academic Year', 'starts_on' => '2026-08-01', 'ends_on' => '2027-07-31'],
        'program' => ['code' => 'PRIMARY', 'name' => 'Primary School'],
        'classes' => [['code' => 'G1', 'name' => 'Grade One', 'sections' => [['code' => 'A', 'name' => 'Section A']]]],
    ], ['Authorization' => 'Bearer '.$session->json('data.token'), 'X-Onboarding-Tenant-ID' => $tenantId])
        ->assertCreated()->assertJsonPath('data.tenant_status', 'active');
    $this->assertDatabaseHas('tenants', ['id' => $tenantId, 'status' => 'active']);
    $this->assertDatabaseCount('tenants', 1);
    app(PostgresTenantScope::class)->activate($tenantId);
    try {
        $this->assertDatabaseHas('tenant_onboarding_steps', ['tenant_id' => $tenantId, 'step_key' => 'launch_readiness', 'status' => 'completed']);
        $this->assertDatabaseHas('tenant_activation_requests', ['tenant_id' => $tenantId, 'status' => 'approved']);
        $this->assertDatabaseHas('tenant_onboarding_runs', ['tenant_id' => $tenantId, 'status' => 'activated']);
        $this->assertDatabaseCount('students', 0);
        $this->assertDatabaseCount('households', 0);
        $this->assertDatabaseCount('guardians', 0);
    } finally {
        app(PostgresTenantScope::class)->clear();
    }
});
