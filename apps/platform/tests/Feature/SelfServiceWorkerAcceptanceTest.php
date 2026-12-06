<?php

use App\Domain\Onboarding\Support\SelfServiceIntakeScope;
use App\Domain\Onboarding\Support\SelfServiceMailTransport;
use App\Jobs\ProvisionSelfServiceSchool;
use App\Mail\SchoolOwnerClaimMail;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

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
    Queue::connection('redis')->pushOn($queue, new ProvisionSelfServiceSchool($id));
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

it('delivers a synthetic claim message through configured SMTP and verifies independent receipt', function (): void {
    if (getenv('ONBOARDING_SMTP_ACCEPTANCE') !== '1') {
        $this->markTestSkipped('External SMTP acceptance requires a dedicated controlled test mailbox and receipt service.');
    }

    $receiptEndpoint = (string) getenv('ONBOARDING_SMTP_RECEIPT_URL');
    $receiptToken = (string) getenv('ONBOARDING_SMTP_RECEIPT_TOKEN');
    $recipient = (string) getenv('ONBOARDING_SMTP_TEST_RECIPIENT');
    expect(filter_var($recipient, FILTER_VALIDATE_EMAIL))->not->toBeFalse();
    expect(str_starts_with($receiptEndpoint, 'https://'))->toBeTrue();
    expect($receiptToken)->not->toBe('');
    config([
        'mail.default' => 'smtp',
        'mail.mailers.smtp.transport' => 'smtp',
        'mail.mailers.smtp.host' => getenv('MAIL_HOST'),
        'mail.mailers.smtp.port' => (int) (getenv('MAIL_PORT') ?: 587),
        'mail.mailers.smtp.username' => getenv('MAIL_USERNAME') ?: null,
        'mail.mailers.smtp.password' => getenv('MAIL_PASSWORD') ?: null,
        'mail.from.address' => getenv('MAIL_FROM_ADDRESS'),
    ]);
    expect(config('mail.default'))->toBe('smtp');
    expect(SelfServiceMailTransport::available())->toBeTrue();

    // No invitation token or real school data is sent in this provider probe.
    $marker = (string) Str::uuid7();
    $url = 'https://school.example.com/smtp-acceptance#probe='.$marker;
    $sent = Mail::to($recipient)->send(new SchoolOwnerClaimMail($url));
    expect($sent)->not->toBeNull();

    // The receipt service must inspect the actual recipient mailbox, not
    // application logs or Laravel's sent-message event.
    $received = false;
    for ($attempt = 0; $attempt < 12; $attempt++) {
        $response = Http::withToken($receiptToken)->timeout(5)->get($receiptEndpoint, [
            'recipient' => $recipient,
            'marker' => $marker,
        ]);
        if ($response->successful() && $response->json('received') === true
            && $response->json('marker') === $marker
            && $response->json('recipient') === $recipient) {
            $received = true;
            break;
        }
        sleep(5);
    }
    expect($received)->toBeTrue('Independent mailbox receipt was not observed.');
});
