<?php

use App\Domain\Communication\Actions\ClaimSmsDelivery;
use App\Domain\Communication\Actions\SendClaimedSms;
use App\Domain\Communication\Contracts\SendqonSendMaterial;
use App\Domain\Communication\Models\CommunicationDeliveryAttempt;
use App\Domain\Communication\Providers\SendqonSmsTransport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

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
        public function resolve(string $tenantId, string $deliveryId, string $secretReferenceId): ?array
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
    expect(app(\\App\\Domain\\Communication\\Providers\\DatabaseSendqonSendMaterial::class)->resolve(
        $context['tenant_id'], $delivery->getKey(), (string) \\Illuminate\\Support\\Str::uuid7(), (string) \\Illuminate\\Support\\Str::uuid7(),
    ))->toBeNull();
    Http::assertNothingSent();
});
