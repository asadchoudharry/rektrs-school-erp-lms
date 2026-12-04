<?php

use App\Domain\Communication\Actions\ClaimSmsDelivery;
use App\Domain\Communication\Models\CommunicationCampaign;
use App\Domain\Communication\Models\CommunicationDelivery;
use App\Domain\Communication\Models\CommunicationDeliveryAttempt;
use App\Domain\Communication\Providers\SendqonSmsProfile;
use App\Domain\Finance\Models\PaymentGatewayProfile;
use App\Domain\Integrations\GovernedIntegrationOperations;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function p1Profile(array $context, bool $secret = true, string $health = 'healthy'): object
{
    $maker = integrationActor($context, 'platform_super_admin');
    $approver = integrationActor($context, 'institution_owner');
    $worker = integrationActor($context, 'integration_worker');
    $ops = app(GovernedIntegrationOperations::class);
    $checksum = hash('sha256', 'p1-config');
    $profile = $ops->stageProfile($maker, [
        'profile_key' => 'p1-sendqon-profile-key',
        'provider_code' => 'sendqon',
        'category' => 'communications',
        'environment' => 'production',
        'version' => 1,
        'capability_codes' => ['sms.send'],
        'endpoint_origin_hash' => hash('sha256', SendqonSmsProfile::ORIGIN),
        'configuration_checksum' => $checksum,
        'expires_at' => now()->addMonth()->toIso8601String(),
    ])['data'];
    $profile = $ops->approveProfile($approver, (string) $profile->id, [
        'configuration_checksum' => $checksum,
        'approval_evidence_checksum' => hash('sha256', 'p1-approval'),
        'active_from' => now()->subMinute()->toIso8601String(),
    ]);

    if ($secret) {
        $ops->rotateSecretReference($approver, (string) $profile->id, [
            'rotation_key' => 'p1-sendqon-rotation-key',
            'secret_reference' => 'vault://test/sendqon/reference',
            'secret_fingerprint_hash' => hash('sha256', 'synthetic-fingerprint'),
            'version' => 1,
            'requested_by_hash' => integrationActorHash($context, $maker),
            'rotation_evidence_checksum' => hash('sha256', 'p1-rotation'),
            'activated_at' => now()->subMinute()->toIso8601String(),
            'expires_at' => now()->addMonth()->toIso8601String(),
        ]);
        $ops->recordHealthCheck($worker, [
            'probe_key' => 'p1-sendqon-authentication',
            'profile_id' => (string) $profile->id,
            'probe_type' => 'authentication',
            'result' => $health,
            'evidence_checksum' => hash('sha256', 'synthetic-health-evidence'),
            'checked_at' => now()->toIso8601String(),
            'expires_at' => now()->addMinutes(10)->toIso8601String(),
        ]);
    }

    PaymentGatewayProfile::query()->create([
        'institution_id' => $context['institution_id'],
        'campus_id' => $context['campus_id'],
        'provider' => 'sendqon',
        'mode' => 'sandbox',
        'status' => 'active',
        'merchant_reference_hash' => hash('sha256', 'synthetic-merchant'),
        'secret_reference' => 'encrypted:synthetic',
        'encrypted_credentials' => ['merchant' => 'synthetic', 'secret' => 'synthetic-token'],
        'allowed_currencies' => ['PKR'],
        'capabilities' => ['sms.send'],
        'configuration_version' => 1,
        'system_actor_id' => $approver->getKey(),
        'verified_at' => now(),
    ]);

    return $profile;
}

function p1Delivery(array $context, array $overrides = [], string $status = 'queued'): CommunicationDelivery
{
    $approver = integrationActor($context, 'institution_owner');
    $campaign = CommunicationCampaign::query()->create(array_merge([
        'institution_id' => $context['institution_id'],
        'campus_id' => $context['campus_id'],
        'name' => 'Synthetic campaign',
        'kind' => 'notice',
        'template_key' => 'test-template',
        'content_checksum' => hash('sha256', 'synthetic-content'),
        'channels' => ['sms'],
        'consent_basis' => 'guardian_consent',
        'timezone' => 'UTC',
        'status' => 'scheduled',
        'requested_by' => $context['actor']->getKey(),
        'approved_by' => $approver->getKey(),
        'approved_at' => now()->subMinute(),
        'scheduled_for' => now()->subMinute(),
    ], $overrides));

    return CommunicationDelivery::query()->create([
        'communication_campaign_id' => $campaign->getKey(),
        'recipient_type' => 'guardian',
        'recipient_id' => (string) Str::uuid7(),
        'channel' => 'sms',
        'destination_hash' => hash('sha256', 'synthetic-destination'),
        'status' => $status,
        'scheduled_for' => now()->subMinute(),
    ]);
}

it('P1-A01 resolves only an approved governed Sendqon profile', function (): void {
    $context = runtimeTenantContext('p1-profile');
    $profile = p1Profile($context);
    expect(app(SendqonSmsProfile::class)->resolve()['profile_id'])->toBe($profile->id);

    $actor = User::query()->create([
        'name' => 'Unauthorized', 'email' => 'p1-unauthorized@example.test',
        'password' => 'not-used-in-test',
    ]);
    expect(fn () => app(GovernedIntegrationOperations::class)->stageProfile($actor, []))
        ->toThrow(AuthorizationException::class);
});

it('P1-A02 and A24 isolate profiles and start new tenants empty', function (): void {
    p1Profile(runtimeTenantContext('p1-first'));
    runtimeTenantContext('p1-second');
    expect(app(SendqonSmsProfile::class)->resolve())->toBeNull()
        ->and(DB::table('tenant_integration_secret_references')->count())->toBe(0);
});

it('P1-A03 refuses to claim without a governed secret reference', function (): void {
    $context = runtimeTenantContext('p1-no-secret');
    p1Profile($context, false);
    $delivery = p1Delivery($context);
    expect(app(ClaimSmsDelivery::class)->execute($delivery->getKey())['status'])->toBe('provider_unavailable')
        ->and($delivery->refresh()->status)->toBe('queued');
});

it('P1-A04 refuses to claim on unsuccessful authentication evidence', function (): void {
    $context = runtimeTenantContext('p1-bad-auth');
    p1Profile($context, true, 'unavailable');
    expect(app(ClaimSmsDelivery::class)->execute(p1Delivery($context)->getKey())['status'])->toBe('provider_unavailable');
});

it('P1-A05 keeps secret reference and fingerprint out of claim metadata', function (): void {
    $context = runtimeTenantContext('p1-secret-metadata');
    p1Profile($context);
    $metadata = app(SendqonSmsProfile::class)->resolve();
    expect($metadata)->not->toHaveKey('secret_reference')
        ->not->toHaveKey('secret_fingerprint_hash');
});

it('P1-A07 and A08 block unapproved or consentless campaigns', function (array $overrides, string $code): void {
    $context = runtimeTenantContext('p1-block');
    $delivery = p1Delivery($context, $overrides);
    expect(app(ClaimSmsDelivery::class)->execute($delivery->getKey())['status'])->toBe('blocked')
        ->and($delivery->refresh()->failure_code)->toBe($code);
})->with([
    'unapproved' => [['status' => 'draft'], 'campaign_not_approved'],
    'consentless' => [['consent_basis' => ''], 'consent_basis_missing'],
]);

it('P1-A09 defers quiet hours without claiming', function (): void {
    $this->travelTo(now('UTC')->setTime(12, 0));
    $context = runtimeTenantContext('p1-quiet');
    $delivery = p1Delivery($context, ['quiet_hours_start' => '11:00', 'quiet_hours_end' => '13:00']);
    $result = app(ClaimSmsDelivery::class)->execute($delivery->getKey());
    expect($result['status'])->toBe('deferred')->and($result['delay'])->toBe(3600)
        ->and(CommunicationDeliveryAttempt::query()->count())->toBe(0);
});

it('P1-A11 and A13 persist one stable claim without HTTP effects', function (): void {
    Http::fake();
    $context = runtimeTenantContext('p1-claim');
    $profile = p1Profile($context);
    $delivery = p1Delivery($context);
    $claims = app(ClaimSmsDelivery::class);
    expect($claims->execute($delivery->getKey())['status'])->toBe('claimed')
        ->and($claims->execute($delivery->getKey())['status'])->toBe('unchanged');
    $attempt = CommunicationDeliveryAttempt::query()->sole();
    expect($attempt->provider_profile_id)->toBe($profile->id)
        ->and($attempt->attempt_key)->toBe('sendqon:'.$attempt->request_checksum)
        ->and($delivery->refresh()->status)->toBe('claimed');
    Http::assertNothingSent();
});

it('P1-A25 leaves a terminal delivery unchanged even when the campaign is no longer scheduled', function (): void {
    $context = runtimeTenantContext('p1-terminal');
    $delivery = p1Delivery($context, ['status' => 'rejected'], 'delivered');
    expect(app(ClaimSmsDelivery::class)->execute($delivery->getKey())['status'])->toBe('unchanged')
        ->and($delivery->refresh()->status)->toBe('delivered');
});

it('rejects an incompatible Sendqon origin at profile staging', function (): void {
    $context = runtimeTenantContext('p1-origin');
    $maker = integrationActor($context, 'platform_super_admin');
    expect(fn () => app(GovernedIntegrationOperations::class)->stageProfile($maker, [
        'provider_code' => 'sendqon', 'category' => 'communications',
        'capability_codes' => ['sms.send'], 'endpoint_origin_hash' => hash('sha256', 'https://example.test'),
    ]))->toThrow(ValidationException::class);
});
