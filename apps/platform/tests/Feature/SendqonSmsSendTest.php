<?php

use App\Domain\Communication\Actions\ClaimSmsDelivery;
use App\Domain\Communication\Actions\SendClaimedSms;
use App\Domain\Communication\Contracts\SendqonSendMaterial;
use App\Domain\Communication\Models\CommunicationDeliveryAttempt;
use App\Domain\Communication\Models\CommunicationMessageTemplate;
use App\Domain\Communication\Providers\DatabaseSendqonSendMaterial;
use App\Domain\Communication\Providers\SendqonSmsTransport;
use App\Domain\Finance\Models\PaymentGatewayCredentialToken;
use App\Domain\Finance\Models\PaymentGatewayProfile;
use App\Domain\Sis\Models\Guardian;
use App\Domain\Sis\Models\Household;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('posts the documented Sendqon SMS contract with stable idempotency', function (): void {
    Http::fake(['https://sendqon.rektrs.com/api/v1/messages/sms' => Http::response(['data' => ['id' => 1043]], 202)]);
    $hash = app(SendqonSmsTransport::class)->submit('synthetic-token', '+12025550143', 'Test notice', 'stable-test-key');
    expect($hash)->toBe(hash('sha256', '1043'));
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->hasHeader('Authorization', 'Bearer synthetic-token')
        && $request->hasHeader('Idempotency-Key', 'stable-test-key')
        && $request->data() === ['to' => '+12025550143', 'body' => 'Test notice']);
});

it('does not equate a non-202 response with acceptance', function (): void {
    Http::fake(['https://sendqon.rektrs.com/*' => Http::response(['data' => ['id' => 1043]], 200)]);
    expect(fn () => app(SendqonSmsTransport::class)->submit('synthetic-token', '+12025550143', 'Test notice', 'stable-test-key'))
        ->toThrow(RuntimeException::class);
});

it('fails closed when governed send material is not bound', function (): void {
    Http::fake();
    app()->offsetUnset(SendqonSendMaterial::class);
    $context = runtimeTenantContext('p1-send-unbound');
    p1Profile($context);
    $delivery = p1Delivery($context);
    app(ClaimSmsDelivery::class)->execute($delivery->getKey());
    app(SendClaimedSms::class)->execute($delivery->getKey());
    expect($delivery->refresh()->status)->toBe('claimed');
    Http::assertNothingSent();
});

it('records provider acceptance once without claiming actual delivery', function (): void {
    Http::fake(['https://sendqon.rektrs.com/*' => Http::response(['data' => ['id' => 1043]], 202)]);
    $context = runtimeTenantContext('p1-send-accepted');
    p1Profile($context);
    $delivery = p1Delivery($context, ['content_checksum' => hash('sha256', 'Test notice')]);
    $delivery->update(['destination_hash' => hash('sha256', '+12025550143')]);
    app()->instance(SendqonSendMaterial::class, new class implements SendqonSendMaterial
    {
        public function resolve(string $tenantId, string $deliveryId, string $secretReferenceId, string $credentialProfileId): ?array
        {
            return ['token' => 'synthetic-token', 'to' => '+12025550143', 'body' => 'Test notice'];
        }
    });
    app(ClaimSmsDelivery::class)->execute($delivery->getKey());
    app(SendClaimedSms::class)->execute($delivery->getKey());
    app(SendClaimedSms::class)->execute($delivery->getKey());
    expect($delivery->refresh()->status)->toBe('provider_accepted')
        ->and($delivery->sent_at)->toBeNull()
        ->and($delivery->delivered_at)->toBeNull()
        ->and(CommunicationDeliveryAttempt::query()->sole()->provider_message_id_hash)->toBe(hash('sha256', '1043'));
    Http::assertSentCount(1);
});

it('fails closed for an unbound production material resolver', function (): void {
    Http::fake();
    $context = runtimeTenantContext('p1-production-binding-unbound');
    $delivery = p1Delivery($context);
    expect(app(DatabaseSendqonSendMaterial::class)->resolve(
        $context['tenant_id'], $delivery->getKey(), (string) Str::uuid7(), (string) Str::uuid7(),
    ))->toBeNull();
    Http::assertNothingSent();
});

it('sends end-to-end using the tenant encrypted Sendqon credential and tenant guardian recipient', function (): void {
    Http::fake(['https://sendqon.rektrs.com/api/v1/messages/sms' => Http::response(['data' => ['id' => 2048]], 202)]);
    $context = runtimeTenantContext('p1-db-binding-send');
    p1Profile($context);
    $gateway = PaymentGatewayProfile::query()->where('provider', 'sendqon')->firstOrFail();
    $reference = (string) Str::uuid7();
    PaymentGatewayCredentialToken::query()->create([
        'id' => $reference,
        'tenant_id' => $context['tenant_id'],
        'institution_id' => $context['institution_id'],
        'payment_gateway_profile_id' => $gateway->getKey(),
        'encrypted_payload' => ['merchant' => 'tenant-merchant', 'secret' => 'tenant-secret-token'],
        'status' => 'consumed',
        'expires_at' => now()->addMinutes(15),
    ]);
    $gateway->forceFill(['secret_reference' => $reference, 'encrypted_credentials' => null])->save();

    $household = Household::query()->create([
        'institution_id' => $context['institution_id'], 'household_number' => 'P1-HH',
        'display_name' => 'Synthetic household', 'status' => 'active',
    ]);
    $guardian = Guardian::query()->create([
        'household_id' => $household->getKey(), 'given_name' => 'Synthetic',
        'phone_ciphertext' => '+12025550143', 'phone_hash' => hash('sha256', '+12025550143'), 'status' => 'active',
    ]);
    $body = 'Approved school notice';
    $template = CommunicationMessageTemplate::query()->create([
        'institution_id' => $context['institution_id'], 'template_key' => 'approved-notice',
        'channel' => 'sms', 'body_encrypted' => $body,
        'content_checksum' => hash('sha256', $body), 'status' => 'published',
    ]);
    $delivery = p1Delivery($context, [
        'template_key' => $template->template_key, 'content_checksum' => hash('sha256', $body),
    ]);
    $delivery->update(['recipient_id' => $guardian->getKey(), 'destination_hash' => hash('sha256', '+12025550143')]);

    expect(app(ClaimSmsDelivery::class)->execute($delivery->getKey())['status'])->toBe('claimed');
    $attempt = CommunicationDeliveryAttempt::query()->sole();
    expect(app(SendqonSendMaterial::class))->toBeInstanceOf(DatabaseSendqonSendMaterial::class);
    expect(app(SendqonSendMaterial::class)->resolve(
        $context['tenant_id'], $delivery->getKey(), $attempt->provider_secret_reference_id, $gateway->getKey(),
    ))->toBe(['token' => 'tenant-secret-token', 'to' => '+12025550143', 'body' => $body]);
    app(SendClaimedSms::class)->execute($delivery->getKey());
    app(SendClaimedSms::class)->execute($delivery->getKey());
    Http::assertSentCount(1);

    expect($delivery->refresh()->status)->toBe('provider_accepted')
        ->and($delivery->sent_at)->toBeNull()
        ->and($delivery->delivered_at)->toBeNull()
        ->and(CommunicationDeliveryAttempt::query()->sole()->provider_credential_profile_id)->toBe($gateway->getKey());
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->hasHeader('Authorization', 'Bearer tenant-secret-token')
        && $request->data() === ['to' => '+12025550143', 'body' => $body]);
});

it('fails closed for an unbound tenant credential and a foreign tenant recipient', function (): void {
    Http::fake();
    $a = runtimeTenantContext('p1-material-tenant-a');
    p1Profile($a);
    $delivery = p1Delivery($a);
    $attempt = CommunicationDeliveryAttempt::query()->create([
        'communication_delivery_id' => $delivery->getKey(), 'attempt_key' => (string) Str::uuid7(),
        'attempt_number' => 1, 'provider' => 'sendqon', 'request_checksum' => hash('sha256', 'foreign-test'),
        'status' => 'claimed', 'attempted_at' => now(),
        'provider_secret_reference_id' => (string) Str::uuid7(),
        'provider_credential_profile_id' => (string) Str::uuid7(),
    ]);
    $b = runtimeTenantContext('p1-material-tenant-b');
    expect(app(DatabaseSendqonSendMaterial::class)->resolve(
        $a['tenant_id'], $delivery->getKey(), $attempt->provider_secret_reference_id, $attempt->provider_credential_profile_id,
    ))->toBeNull();
    expect(app(DatabaseSendqonSendMaterial::class)->resolve(
        $b['tenant_id'], (string) Str::uuid7(), (string) Str::uuid7(), (string) Str::uuid7(),
    ))->toBeNull();
    Http::assertNothingSent();
});

it('refuses to send when the tenant credential profile is switched to production mode', function (): void {
    Http::fake();
    $context = runtimeTenantContext('p1-production-mode-rejected');
    p1Profile($context);
    $delivery = p1Delivery($context);
    expect(app(ClaimSmsDelivery::class)->execute($delivery->getKey())['status'])->toBe('claimed');

    $gateway = PaymentGatewayProfile::query()->where('provider', 'sendqon')->firstOrFail();
    $gateway->forceFill(['mode' => 'production'])->save();

    app(SendClaimedSms::class)->execute($delivery->getKey());

    expect($delivery->refresh()->status)->toBe('claimed');
    Http::assertNothingSent();
});
