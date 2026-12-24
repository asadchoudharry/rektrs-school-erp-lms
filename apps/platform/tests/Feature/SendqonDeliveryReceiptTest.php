<?php

use App\Domain\Communication\Models\CommunicationCampaign;
use App\Domain\Communication\Models\CommunicationDelivery;
use App\Domain\Communication\Models\CommunicationDeliveryAttempt;
use App\Domain\Finance\Models\PaymentGatewayCredentialToken;
use App\Domain\Finance\Models\PaymentGatewayProfile;
use App\Domain\Identity\Models\TenantMembership;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

uses(RefreshDatabase::class);

function p1ReceiptSetup(string $label): array
{
    $context = runtimeTenantContext($label);
    $secret = Str::random(64);
    $worker = User::query()->create([
        'name' => 'Synthetic delivery worker',
        'email' => Str::uuid7().'@example.com',
        'password' => Str::random(64),
        'status' => 'active',
    ]);
    TenantMembership::query()->create([
        'user_id' => $worker->getKey(),
        'role_key' => 'communications_delivery_worker',
        'permissions' => ['communications.delivery_events.ingest'],
        'status' => 'active',
        'accepted_at' => now(),
    ]);
    $reference = (string) Str::uuid7();
    $profile = PaymentGatewayProfile::query()->create([
        'institution_id' => $context['institution_id'],
        'campus_id' => $context['campus_id'],
        'provider' => 'sendqon',
        'mode' => 'sandbox',
        'status' => 'active',
        'merchant_reference_hash' => hash('sha256', 'synthetic-merchant'),
        'secret_reference' => $reference,
        'allowed_currencies' => ['PKR'],
        'capabilities' => ['sms.send'],
        'configuration_version' => 1,
        'system_actor_id' => $worker->getKey(),
        'verified_at' => now(),
    ]);
    PaymentGatewayCredentialToken::query()->create([
        'id' => $reference,
        'tenant_id' => $context['tenant_id'],
        'institution_id' => $context['institution_id'],
        'payment_gateway_profile_id' => $profile->getKey(),
        'encrypted_payload' => ['merchant' => 'synthetic', 'secret' => $secret],
        'status' => 'consumed',
        'expires_at' => now()->addMinutes(15),
    ]);
    $token = $worker->createToken(
        'sendqon-delivery-'.$profile->getKey(),
        ['tenant:'.$context['tenant_id'], 'tenant:access', 'communications.delivery_events.ingest'],
        now()->addHour(),
    )->plainTextToken;

    return [...$context, 'worker' => $worker, 'profile' => $profile, 'token' => $token, 'secret' => $secret];
}

function p1ReceiptDelivery(array $setup, string $messageId, string $status = 'provider_accepted'): CommunicationDelivery
{
    $approver = User::query()->create([
        'name' => 'Synthetic approver',
        'email' => Str::uuid7().'@example.com',
        'password' => 'not-used-in-test',
        'status' => 'active',
    ]);
    $campaign = CommunicationCampaign::query()->create([
        'institution_id' => $setup['institution_id'],
        'campus_id' => $setup['campus_id'],
        'name' => 'Synthetic campaign',
        'kind' => 'notice',
        'template_key' => 'test-template',
        'content_checksum' => hash('sha256', 'synthetic-content'),
        'channels' => ['sms'],
        'consent_basis' => 'guardian_consent',
        'timezone' => 'UTC',
        'status' => 'scheduled',
        'requested_by' => $setup['actor']->getKey(),
        'approved_by' => $approver->getKey(),
        'approved_at' => now()->subMinute(),
        'scheduled_for' => now()->subMinute(),
    ]);
    $delivery = CommunicationDelivery::query()->create([
        'communication_campaign_id' => $campaign->getKey(),
        'recipient_type' => 'guardian',
        'recipient_id' => (string) Str::uuid7(),
        'channel' => 'sms',
        'destination_hash' => hash('sha256', 'synthetic-destination'),
        'status' => $status,
        'provider_message_id_hash' => hash('sha256', $messageId),
        'scheduled_for' => now()->subMinute(),
        'sent_at' => now()->subMinute(),
    ]);
    CommunicationDeliveryAttempt::query()->create([
        'communication_delivery_id' => $delivery->getKey(),
        'attempt_key' => 'sendqon:receipt-'.substr(hash('sha256', $messageId), 0, 16),
        'attempt_number' => 1,
        'provider' => 'sendqon',
        'request_checksum' => hash('sha256', 'receipt-test'),
        'provider_message_id_hash' => hash('sha256', $messageId),
        'status' => $status,
        'attempted_at' => now()->subMinute(),
    ]);

    return $delivery;
}

function p1ReceiptPost(TestCase $test, array $setup, array $body): TestResponse
{
    app('auth')->forgetGuards();

    $response = $test->postJson(
        '/api/v1/communications/providers/sendqon/'.$setup['profile']->getKey().'/delivery-callbacks',
        $body,
        [...$setup['headers'], 'Authorization' => 'Bearer '.$setup['token']],
    );

    // The request cycle clears the test tenant context; restore it so the
    // test can keep reading tenant-scoped models afterwards.
    activateTestTenantContext($setup);

    return $response;
}

function p1ReceiptBody(array $payload, string $secret, int $version = 1): array
{
    return [
        'configuration_version' => $version,
        'payload' => $payload,
        'signature' => hash_hmac('sha256', json_encode($payload, JSON_THROW_ON_ERROR), $secret),
    ];
}

it('P1-R01 reconciles a delivered callback end to end and replays it idempotently', function (): void {
    $setup = p1ReceiptSetup('p1-receipt-delivered');
    $messageId = 'fixture-message-delivered';
    $delivery = p1ReceiptDelivery($setup, $messageId);
    $payload = ['id' => 'fixture-event-delivered', 'message_id' => $messageId, 'status' => 'delivered', 'occurred_at' => '2026-12-07T10:00:00+00:00'];

    $receiptId = p1ReceiptPost($this, $setup, p1ReceiptBody($payload, $setup['secret']))
        ->assertOk()
        ->assertJsonPath('meta.replayed', false)
        ->assertJsonPath('meta.applied', true)
        ->json('data.id');

    expect($delivery->fresh()->status)->toBe('delivered')
        ->and($delivery->fresh()->delivered_at)->not->toBeNull()
        ->and($delivery->fresh()->failure_code)->toBeNull()
        ->and(CommunicationDeliveryAttempt::query()->where('communication_delivery_id', $delivery->getKey())->first()->status)->toBe('delivered');

    app(PostgresTenantScope::class)->activate($setup['tenant_id']);
    expect(DB::table('communication_delivery_receipts')->where('provider_event_id', 'fixture-event-delivered')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'communications.delivery_receipt.delivered')->count())->toBe(1);
    app(PostgresTenantScope::class)->clear();

    p1ReceiptPost($this, $setup, p1ReceiptBody($payload, $setup['secret']))
        ->assertOk()
        ->assertJsonPath('meta.replayed', true)
        ->assertJsonPath('meta.applied', false)
        ->assertJsonPath('data.id', $receiptId);

    app(PostgresTenantScope::class)->activate($setup['tenant_id']);
    expect(DB::table('communication_delivery_receipts')->where('provider_event_id', 'fixture-event-delivered')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'communications.delivery_receipt.delivered')->count())->toBe(1);
    app(PostgresTenantScope::class)->clear();
});

it('P1-R02 reconciles a failed callback with a bounded failure code', function (): void {
    $setup = p1ReceiptSetup('p1-receipt-failed');
    $messageId = 'fixture-message-failed';
    $delivery = p1ReceiptDelivery($setup, $messageId);
    $payload = ['id' => 'fixture-event-failed', 'message_id' => $messageId, 'status' => 'failed', 'failure_code' => 'sendqon_no_route'];

    p1ReceiptPost($this, $setup, p1ReceiptBody($payload, $setup['secret']))
        ->assertOk()
        ->assertJsonPath('meta.replayed', false)
        ->assertJsonPath('meta.applied', true);

    expect($delivery->fresh()->status)->toBe('failed')
        ->and($delivery->fresh()->failure_code)->toBe('sendqon_no_route')
        ->and(CommunicationDeliveryAttempt::query()->where('communication_delivery_id', $delivery->getKey())->first()->status)->toBe('failed')
        ->and(CommunicationDeliveryAttempt::query()->where('communication_delivery_id', $delivery->getKey())->first()->failure_code)->toBe('sendqon_no_route');
});

it('P1-R03 records a pending receipt without moving the delivery', function (): void {
    $setup = p1ReceiptSetup('p1-receipt-pending');
    $messageId = 'fixture-message-pending';
    $delivery = p1ReceiptDelivery($setup, $messageId);
    $payload = ['id' => 'fixture-event-pending', 'message_id' => $messageId, 'status' => 'pending'];

    p1ReceiptPost($this, $setup, p1ReceiptBody($payload, $setup['secret']))
        ->assertOk()
        ->assertJsonPath('meta.replayed', false)
        ->assertJsonPath('meta.applied', false);

    expect($delivery->fresh()->status)->toBe('provider_accepted');

    app(PostgresTenantScope::class)->activate($setup['tenant_id']);
    expect(DB::table('communication_delivery_receipts')->where('provider_event_id', 'fixture-event-pending')->where('status', 'pending')->count())->toBe(1);
    app(PostgresTenantScope::class)->clear();
});

it('P1-R04 rejects a bad signature, an unknown message and a changed replay payload', function (): void {
    $setup = p1ReceiptSetup('p1-receipt-rejections');
    $messageId = 'fixture-message-rejections';
    p1ReceiptDelivery($setup, $messageId);
    $payload = ['id' => 'fixture-event-rejections', 'message_id' => $messageId, 'status' => 'delivered'];

    p1ReceiptPost($this, $setup, [...p1ReceiptBody($payload, $setup['secret']), 'signature' => 'invalid'])
        ->assertUnprocessable();

    $unknown = ['id' => 'fixture-event-unknown', 'message_id' => 'unknown-message-id', 'status' => 'delivered'];
    p1ReceiptPost($this, $setup, p1ReceiptBody($unknown, $setup['secret']))
        ->assertUnprocessable();

    p1ReceiptPost($this, $setup, p1ReceiptBody($payload, $setup['secret']))->assertOk();
    $changed = ['id' => 'fixture-event-rejections', 'message_id' => $messageId, 'status' => 'failed', 'failure_code' => 'sendqon_no_route'];
    p1ReceiptPost($this, $setup, p1ReceiptBody($changed, $setup['secret']))
        ->assertUnprocessable();

    app(PostgresTenantScope::class)->activate($setup['tenant_id']);
    expect(DB::table('communication_delivery_receipts')->count())->toBe(1)
        ->and(DB::table('communication_delivery_receipts')->where('provider_event_id', 'fixture-event-unknown')->count())->toBe(0);
    app(PostgresTenantScope::class)->clear();
});

it('P1-R05 rejects callers without the delivery worker contract', function (): void {
    $setup = p1ReceiptSetup('p1-receipt-contract');
    $messageId = 'fixture-message-contract';
    p1ReceiptDelivery($setup, $messageId);
    $payload = ['id' => 'fixture-event-contract', 'message_id' => $messageId, 'status' => 'delivered'];

    $wrongNameToken = $setup['worker']->createToken(
        'wrong-token-name',
        ['tenant:'.$setup['tenant_id'], 'tenant:access', 'communications.delivery_events.ingest'],
        now()->addHour(),
    )->plainTextToken;
    app('auth')->forgetGuards();
    $this->postJson(
        '/api/v1/communications/providers/sendqon/'.$setup['profile']->getKey().'/delivery-callbacks',
        p1ReceiptBody($payload, $setup['secret']),
        [...$setup['headers'], 'Authorization' => 'Bearer '.$wrongNameToken],
    )->assertForbidden();

    // The request cycle cleared the test tenant context; restore it before
    // touching tenant-scoped rows again.
    activateTestTenantContext($setup);

    // Same worker, same profile, same token — but without the ingest
    // permission the membership gate must refuse the call. (A second Sendqon
    // sandbox profile cannot exist in this tenant: payment_gateway_profiles
    // is unique on tenant + institution + provider + mode.)
    DB::table('tenant_memberships')->where('user_id', $setup['worker']->getKey())
        ->update(['permissions' => json_encode(['communications.templates.manage'], JSON_THROW_ON_ERROR)]);
    app('auth')->forgetGuards();
    $this->postJson(
        '/api/v1/communications/providers/sendqon/'.$setup['profile']->getKey().'/delivery-callbacks',
        p1ReceiptBody($payload, $setup['secret']),
        [...$setup['headers'], 'Authorization' => 'Bearer '.$setup['token']],
    )->assertForbidden();

    app(PostgresTenantScope::class)->activate($setup['tenant_id']);
    expect(DB::table('communication_delivery_receipts')->count())->toBe(0);
    app(PostgresTenantScope::class)->clear();
});

it('P1-R06 never regresses an already delivered message', function (): void {
    $setup = p1ReceiptSetup('p1-receipt-terminal');
    $messageId = 'fixture-message-terminal';
    $delivery = p1ReceiptDelivery($setup, $messageId);

    p1ReceiptPost($this, $setup, p1ReceiptBody(
        ['id' => 'fixture-event-terminal-1', 'message_id' => $messageId, 'status' => 'delivered'],
        $setup['secret'],
    ))->assertOk()->assertJsonPath('meta.applied', true);

    p1ReceiptPost($this, $setup, p1ReceiptBody(
        ['id' => 'fixture-event-terminal-2', 'message_id' => $messageId, 'status' => 'failed', 'failure_code' => 'sendqon_no_route'],
        $setup['secret'],
    ))->assertOk()->assertJsonPath('meta.applied', false);

    expect($delivery->fresh()->status)->toBe('delivered')
        ->and($delivery->fresh()->failure_code)->toBeNull();

    app(PostgresTenantScope::class)->activate($setup['tenant_id']);
    expect(DB::table('communication_delivery_receipts')->where('provider_message_id_hash', hash('sha256', $messageId))->count())->toBe(2);
    app(PostgresTenantScope::class)->clear();
});

it('P1-R07 returns the bounded receipt history projection with pagination and status filters', function (): void {
    $setup = p1ReceiptSetup('p1-receipt-history');
    $messageId = 'fixture-message-history';
    $delivery = p1ReceiptDelivery($setup, $messageId);
    p1ReceiptPost($this, $setup, p1ReceiptBody(
        ['id' => 'fixture-event-history-pending', 'message_id' => $messageId, 'status' => 'pending'],
        $setup['secret'],
    ))->assertOk();
    $receiptId = p1ReceiptPost($this, $setup, p1ReceiptBody(
        ['id' => 'fixture-event-history-delivered', 'message_id' => $messageId, 'status' => 'delivered'],
        $setup['secret'],
    ))->assertOk()->json('data.id');

    // Rehydrate the administrator so database defaults are loaded, and exercise
    // the same persisted Sanctum authentication path as a real history request.
    $admin = $setup['actor']->refresh();
    expect($admin->status)->toBe('active');
    $adminToken = $admin->createToken(
        'receipt-history-test',
        ['tenant:'.$setup['tenant_id'], 'tenant:access'],
        now()->addHour(),
    )->plainTextToken;
    $headers = [...$setup['headers'], 'Authorization' => 'Bearer '.$adminToken];

    $url = '/api/v1/communications/delivery-receipts?'.http_build_query([
        'delivery_id' => $delivery->getKey(),
        'per_page' => 1,
    ]);
    app('auth')->forgetGuards();
    $this->getJson($url, $headers)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('meta.per_page', 1)
        ->assertJsonPath('meta.last_page', 2);

    app('auth')->forgetGuards();
    $this->getJson($url.'&status=delivered', $headers)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $receiptId)
        ->assertJsonPath('data.0.delivery_id', (string) $delivery->getKey())
        ->assertJsonPath('data.0.campaign_id', (string) $delivery->communication_campaign_id)
        ->assertJsonPath('data.0.campaign_name', 'Synthetic campaign')
        ->assertJsonPath('data.0.provider', 'sendqon')
        ->assertJsonPath('data.0.status', 'delivered')
        ->assertJsonPath('data.0.delivery_status', 'delivered')
        ->assertJsonPath('data.0.failure_code', null)
        ->assertJsonMissingPath('data.0.provider_event_id')
        ->assertJsonMissingPath('data.0.provider_message_id_hash')
        ->assertJsonPath('meta.total', 1);

    app('auth')->forgetGuards();
    $this->getJson('/api/v1/communications/delivery-receipts', $headers)
        ->assertUnprocessable();

    app('auth')->forgetGuards();
    $this->getJson($url, [...$setup['headers'], 'Authorization' => 'Bearer '.$setup['token']])
        ->assertForbidden();
});
