<?php

use App\Domain\Onboarding\Support\SelfServiceIntakeScope;
use App\Domain\Onboarding\Support\SelfServiceMailTransport;
use App\Domain\Onboarding\Support\SystemActor;
use App\Mail\SchoolOwnerClaimMail;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

it('defines a symmetric forced-RLS delete policy for self-service intake', function (): void {
    $policies = DB::table('pg_policies')
        ->where('schemaname', DB::scalar('SELECT current_schema()'))
        ->where('tablename', 'self_service_onboarding_requests')
        ->pluck('cmd', 'policyname');
    expect($policies->get('self_service_intake_scope'))->toBe('ALL')
        ->and($policies->get('self_service_intake_delete'))->toBe('DELETE');
    expect(DB::table('pg_policies')->where('schemaname', DB::scalar('SELECT current_schema()'))->where('tablename', 'self_service_onboarding_requests')->where('policyname', 'self_service_intake_delete')->value('permissive'))->toBe('RESTRICTIVE');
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
    $payload = [
        'school_name' => 'Synthetic School', 'campus_name' => 'Main Campus',
        'owner_email' => 'owner@example.com', 'plan_code' => 'school-starter', 'privacy_accepted' => true,
    ];
    for ($i = 0; $i < 5; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.($i + 1)])
            ->postJson('/api/v1/public/self-service-signup', $payload, ['Idempotency-Key' => 'recipient-test-0000'.$i])->assertAccepted();
    }
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.6'])
        ->postJson('/api/v1/public/self-service-signup', $payload, ['Idempotency-Key' => 'recipient-test-00006'])->assertTooManyRequests();
    for ($i = 0; $i < 10; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.10'])
            ->postJson('/api/v1/public/self-service-signup', [...$payload, 'owner_email' => 'ip-owner'.$i.'@example.com'], ['Idempotency-Key' => 'ip-limit-test-0000'.$i])->assertAccepted();
    }
    $this->postJson('/api/v1/public/self-service-signup', [...$payload, 'owner_email' => 'blocked@example.com'], ['Idempotency-Key' => 'ip-limit-test-00011'])->assertTooManyRequests();
    $this->assertDatabaseCount('tenants', 0);
});

it('rejects signup when the mail transport is unavailable', function (): void {
    config(['onboarding.self_service' => true, 'mail.default' => 'array']);
    $this->seed(DatabaseSeeder::class);
    Queue::fake();
    $this->postJson('/api/v1/public/self-service-signup', [
        'school_name' => 'Synthetic School', 'campus_name' => 'Main Campus',
        'owner_email' => 'owner@example.com', 'plan_code' => 'school-starter', 'privacy_accepted' => true,
    ], ['Idempotency-Key' => 'mail-guard-test-123456'])->assertStatus(503);
    $this->assertDatabaseCount('tenants', 0);
});

it('reuses the canonical automation identity under tenant scope', function (): void {
    config(['onboarding.self_service' => true]);
    $this->seed(DatabaseSeeder::class);
    $first = SystemActor::run(static fn (User $actor): string => (string) $actor->getKey());
    $scope = app(PostgresTenantScope::class);
    $scope->activate('019b0000-0000-7000-8000-000000000099');
    try {
        $second = SystemActor::run(static fn (User $actor): string => (string) $actor->getKey());
        expect($second)->toBe($first);
    } finally {
        $scope->clear();
    }
});

it('keeps self service disabled by default', function (): void {
    config(['onboarding.self_service' => false]);
    $this->getJson('/api/v1/public/plans')->assertNotFound();
    $this->postJson('/api/v1/public/self-service-signup')->assertNotFound();
});

it('provisions, emails, claims and activates without an operator', function (): void {
    config(['onboarding.self_service' => true, 'onboarding.claim_origin' => 'https://school.example.com']);
    $this->seed(DatabaseSeeder::class);
    config([
        'queue.default' => 'sync',
        'mail.default' => 'smtp',
        'mail.mailers.smtp.transport' => 'smtp',
        'mail.mailers.smtp.host' => 'smtp.example.org',
        'mail.mailers.smtp.port' => 587,
        'mail.from.address' => 'noreply@school.example.org',
    ]);
    $email = 'onboarding-automation+'.strtolower((string) config('onboarding.system_actor_id')).'@service.invalid';
    User::query()->where('email', $email)->delete();
    expect(User::query()->where('email', $email)->exists())->toBeFalse();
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
    expect($mail->hasTo($payload['owner_email']))->toBeTrue()
        ->and(parse_url($mail->claimUrl, PHP_URL_SCHEME))->toBe('https')
        ->and(parse_url($mail->claimUrl, PHP_URL_PATH))->toBe('/school-owner/onboarding');
    parse_str(parse_url($mail->claimUrl, PHP_URL_FRAGMENT), $claim);
    expect($claim)->toHaveKeys(['tenant_id', 'invitation_id', 'invitation_token'])
        ->and($claim['invitation_token'])->toBeString()->not->toBeEmpty();
    $password = ('TEST-ONLY-PLACEHOLDER!'.str_repeat('a', 16).'1');
    $this->postJson('/api/v1/auth/fresh-school-owner/claim', [
        ...$claim, 'email' => $payload['owner_email'], 'name' => 'Synthetic Owner', 'password' => $password,
    ])->assertSuccessful();
    $session = $this->postJson('/api/v1/auth/fresh-school-owner/setup-session', [
        'tenant_id' => $claim['tenant_id'], 'email' => $payload['owner_email'], 'password' => $password,
    ])->assertCreated()->assertJsonPath('data.next_step', 'Configure first academic year, classes and sections. The server verifies readiness and activates the school automatically.');
    $this->postJson('/api/v1/auth/fresh-school-owner/academic-setup', [
        'session' => ['code' => '2026-27', 'name' => 'Academic Year', 'starts_on' => '2026-08-01', 'ends_on' => '2027-07-31'],
        'program' => ['code' => 'PRIMARY', 'name' => 'Primary School'],
        'classes' => [['code' => 'G1', 'name' => 'Grade One', 'sections' => [['code' => 'A', 'name' => 'Section A']]]],
    ], ['Authorization' => 'Bearer '.$session->json('data.token'), 'X-Onboarding-Tenant-ID' => $claim['tenant_id']])->assertCreated()->assertJsonPath('data.tenant_status', 'active');
    $this->assertDatabaseHas('tenants', ['id' => $claim['tenant_id'], 'status' => 'active']);
    $this->assertDatabaseCount('tenants', 1);
    $system = User::query()->where('email', $email)->firstOrFail();
    expect(User::query()->where('email', $email)->count())->toBe(1);
    $this->seed(DatabaseSeeder::class);
    expect(User::query()->where('email', $email)->count())->toBe(1);
    expect(Gate::forUser($system)->allows('platform.tenants.create'))->toBeFalse();
    expect(Gate::forUser($system)->allows('platform.onboarding.approve'))->toBeFalse();
    app(PostgresTenantScope::class)->activate($claim['tenant_id']);
    $this->assertDatabaseHas('tenant_memberships', ['tenant_id' => $claim['tenant_id'], 'role_key' => 'tenant_owner', 'status' => 'pending_mfa']);
    $this->assertDatabaseHas('tenant_activation_requests', ['tenant_id' => $claim['tenant_id'], 'status' => 'approved']);
    $this->assertDatabaseHas('audit_events', [
        'tenant_id' => $claim['tenant_id'],
        'actor_id' => $system->getKey(),
        'action' => 'platform.onboarding.activation.approved',
        'metadata->approval_mode' => 'self_service_server_preflight',
        'metadata->explicit_review_confirmed' => false,
    ]);
    $this->assertDatabaseCount('students', 0);
    $this->assertDatabaseCount('households', 0);
    $this->assertDatabaseCount('guardians', 0);
    app(PostgresTenantScope::class)->clear();
});

it('fails closed for log array placeholder and incomplete SMTP transports', function (): void {
    $base = [
        'mail.mailers.smtp' => [
            'transport' => 'smtp',
            'host' => 'smtp.example.net',
            'port' => 587,
            'username' => null,
            'password' => null,
        ],
        'mail.from.address' => 'notifications@school.example.org',
    ];

    config($base + ['mail.default' => 'log']);
    expect(SelfServiceMailTransport::available())->toBeFalse();

    config($base + ['mail.default' => 'array']);
    expect(SelfServiceMailTransport::available())->toBeFalse();

    config($base + ['mail.default' => 'smtp', 'mail.from.address' => 'noreply@example.com']);
    expect(SelfServiceMailTransport::available())->toBeFalse();

    config($base + ['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1']);
    expect(SelfServiceMailTransport::available())->toBeFalse();

    config($base + ['mail.default' => 'smtp', 'mail.mailers.smtp.port' => 70000]);
    expect(SelfServiceMailTransport::available())->toBeFalse();

    config($base + ['mail.default' => 'smtp']);
    expect(SelfServiceMailTransport::available())->toBeTrue();
});

it('requires provider transport configuration and credentials before accepting signup readiness', function (): void {
    config([
        'mail.default' => 'ses',
        'mail.from.address' => 'notifications@school.example.org',
        'mail.mailers.ses' => ['transport' => 'ses'],
        'services.ses.key' => 'test-key-placeholder',
        'services.ses.secret' => 'test-secret-placeholder',
        'services.ses.region' => 'us-east-1',
    ]);
    expect(SelfServiceMailTransport::available())->toBeTrue();

    config(['mail.mailers.ses' => null]);
    expect(SelfServiceMailTransport::available())->toBeFalse();
});
