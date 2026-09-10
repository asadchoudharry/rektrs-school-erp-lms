<?php

use App\Domain\Integrations\GovernedIntegrationOperations;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function integrationActor(array $context, string $role): User
{
    $actor = User::query()->create([
        'name' => ucfirst(str_replace('_', ' ', $role)),
        'email' => $role.'-'.Str::lower(Str::random(8)).'@example.test',
        'password' => 'not-used-in-test',
        'platform_role' => $role,
        'status' => 'active',
        'email_verified_at' => now(),
        'platform_mfa_verified_at' => now(),
    ]);

    activateTestTenantContext($context);

    return $actor;
}

function integrationActorHash(array $context, User $actor): string
{
    return hash('sha256', $context['tenant_id'].'|'.$actor->getAuthIdentifier());
}

function activeIntegrationProfile(
    array $context,
    GovernedIntegrationOperations $operations,
    User $maker,
    User $approver,
    string $suffix,
): object {
    activateTestTenantContext($context);
    $configurationChecksum = hash('sha256', "integration-profile-{$suffix}");
    $staged = $operations->stageProfile($maker, [
        'profile_key' => "integration-profile-key-{$suffix}",
        'provider_code' => 'stripe',
        'category' => 'payments',
        'environment' => 'sandbox',
        'version' => 1,
        'capability_codes' => ['payments.capture', 'payments.refund'],
        'endpoint_origin_hash' => hash('sha256', "https://provider-{$suffix}.example.test"),
        'configuration_checksum' => $configurationChecksum,
        'expires_at' => now()->addMonths(6)->toIso8601String(),
    ]);

    return $operations->approveProfile($approver, (string) $staged['data']->id, [
        'configuration_checksum' => $configurationChecksum,
        'approval_evidence_checksum' => hash('sha256', "integration-profile-approval-{$suffix}"),
        'active_from' => now()->subMinute()->toIso8601String(),
    ]);
}

it('replays exact profile staging and approval after profile state advances', function (): void {
    $context = runtimeTenantContext('integration-profile-replay');
    $maker = integrationActor($context, 'platform_super_admin');
    $approver = integrationActor($context, 'institution_owner');
    $operations = app(GovernedIntegrationOperations::class);
    $configurationChecksum = hash('sha256', 'integration-profile-replay-configuration');
    $expiresAt = now()->addMonths(6)->toIso8601String();
    $input = [
        'profile_key' => 'integration-profile-replay-key',
        'provider_code' => 'stripe',
        'category' => 'payments',
        'environment' => 'sandbox',
        'version' => 1,
        'capability_codes' => ['payments.refund', 'payments.capture'],
        'endpoint_origin_hash' => hash('sha256', 'integration-profile-replay-origin'),
        'configuration_checksum' => $configurationChecksum,
        'expires_at' => $expiresAt,
    ];

    $staged = $operations->stageProfile($maker, $input);
    $stageReplay = $operations->stageProfile($maker, [
        ...$input,
        'capability_codes' => ['payments.capture', 'payments.refund'],
    ]);
    $activeFrom = now()->subMinute()->toIso8601String();
    $approval = [
        'configuration_checksum' => $configurationChecksum,
        'approval_evidence_checksum' => hash('sha256', 'integration-profile-replay-approval'),
        'active_from' => $activeFrom,
    ];
    $approved = $operations->approveProfile($approver, (string) $staged['data']->id, $approval);
    $approvalReplay = $operations->approveProfile($approver, (string) $staged['data']->id, $approval);
    $stageReplayAfterApproval = $operations->stageProfile($maker, [
        ...$input,
        'capability_codes' => ['payments.capture', 'payments.refund'],
    ]);

    expect($staged['replayed'])->toBeFalse()
        ->and($stageReplay['replayed'])->toBeTrue()
        ->and($approved->status)->toBe('active')
        ->and($approvalReplay->status)->toBe('active')
        ->and($stageReplayAfterApproval['replayed'])->toBeTrue()
        ->and(DB::table('tenant_integration_profiles')->count())->toBe(1);

    expect(fn () => $operations->stageProfile($maker, [
        ...$input,
        'capability_codes' => ['payments.capture'],
    ]))->toThrow(ValidationException::class);
});

it('binds webhook release to the recorded receiver and keeps release replay idempotent', function (): void {
    $context = runtimeTenantContext('integration-webhook-release');
    $maker = integrationActor($context, 'platform_super_admin');
    $approver = integrationActor($context, 'institution_owner');
    $worker = integrationActor($context, 'integration_worker');
    $operations = app(GovernedIntegrationOperations::class);
    $profile = activeIntegrationProfile($context, $operations, $maker, $approver, 'webhook-release');
    $payloadChecksum = hash('sha256', 'integration-webhook-payload');
    $occurredAt = now()->subMinute()->toIso8601String();
    $webhookInput = [
        'profile_id' => (string) $profile->id,
        'provider_event_id' => 'provider-event-webhook-001',
        'event_type' => 'payment.succeeded',
        'payload_checksum' => $payloadChecksum,
        'signature_fingerprint_hash' => hash('sha256', 'integration-webhook-signature'),
        'signature_valid' => true,
        'timestamp_fresh' => true,
        'quarantine_reason_code' => null,
        'provider_occurred_at' => $occurredAt,
    ];

    $received = $operations->ingestWebhook($worker, $webhookInput);
    $receivedReplay = $operations->ingestWebhook($worker, $webhookInput);
    $releasedAt = now()->toIso8601String();
    $releaseInput = [
        'received_by_hash' => integrationActorHash($context, $worker),
        'payload_checksum' => $payloadChecksum,
        'release_evidence_checksum' => hash('sha256', 'integration-webhook-release-evidence'),
        'released_at' => $releasedAt,
    ];

    expect(fn () => $operations->releaseWebhook($approver, (string) $received['data']->id, [
        ...$releaseInput,
        'received_by_hash' => hash('sha256', 'forged-receiver'),
    ]))->toThrow(ValidationException::class);

    $released = $operations->releaseWebhook($approver, (string) $received['data']->id, $releaseInput);
    $releaseReplay = $operations->releaseWebhook($approver, (string) $received['data']->id, $releaseInput);

    expect($received['replayed'])->toBeFalse()
        ->and($receivedReplay['replayed'])->toBeTrue()
        ->and($released->status)->toBe('released')
        ->and((int) $released->replay_count)->toBe(1)
        ->and((int) $releaseReplay->replay_count)->toBe(1)
        ->and(DB::table('tenant_integration_audit_receipts')
            ->where('event_type', 'integration.webhook.released')
            ->count())->toBe(1);

    expect(fn () => $operations->ingestWebhook($worker, [
        ...$webhookInput,
        'signature_valid' => false,
    ]))->toThrow(ValidationException::class);
});

it('uses service-account rate limits and does not consume quota for exact delivery replay', function (): void {
    $context = runtimeTenantContext('integration-delivery-rate-limit');
    $maker = integrationActor($context, 'platform_super_admin');
    $approver = integrationActor($context, 'institution_owner');
    $worker = integrationActor($context, 'integration_worker');
    $operations = app(GovernedIntegrationOperations::class);
    $profile = activeIntegrationProfile($context, $operations, $maker, $approver, 'delivery-rate-limit');
    $subjectHash = hash('sha256', 'integration-delivery-subject');

    $operations->issueServiceAccount($approver, [
        'account_key' => 'integration-service-account-delivery-001',
        'profile_id' => (string) $profile->id,
        'subject_reference_hash' => $subjectHash,
        'scope_codes' => ['payments.capture'],
        'credential_fingerprint_hash' => hash('sha256', 'integration-delivery-credential'),
        'credential_secret_reference' => 'vault://integration/delivery/account-001',
        'rate_limit_per_minute' => 2,
        'requested_by_hash' => integrationActorHash($context, $maker),
        'issued_at' => now()->subMinute()->toIso8601String(),
        'expires_at' => now()->addDays(30)->toIso8601String(),
    ]);

    $requestChecksum = hash('sha256', 'integration-delivery-request');
    $attemptedAt = now()->toIso8601String();
    $firstInput = [
        'delivery_key' => 'integration-delivery-key-001',
        'profile_id' => (string) $profile->id,
        'subject_reference_hash' => $subjectHash,
        'operation_code' => 'payments.capture',
        'request_checksum' => $requestChecksum,
        'attempt_number' => 1,
        'rate_limit_per_minute' => 2,
        'status' => 'retry_scheduled',
        'response_status_code' => 503,
        'response_fingerprint_hash' => hash('sha256', 'integration-delivery-response-1'),
        'failure_code' => 'provider_unavailable',
        'attempted_at' => $attemptedAt,
        'next_retry_at' => now()->addMinute()->toIso8601String(),
    ];

    $first = $operations->recordDeliveryAttempt($worker, $firstInput);
    $replay = $operations->recordDeliveryAttempt($worker, $firstInput);
    $consumedAfterReplay = (int) DB::table('tenant_integration_rate_limit_windows')->value('consumed_count');

    expect($first['replayed'])->toBeFalse()
        ->and($replay['replayed'])->toBeTrue()
        ->and($consumedAfterReplay)->toBe(1);

    expect(fn () => $operations->recordDeliveryAttempt($worker, [
        ...$firstInput,
        'rate_limit_per_minute' => 99,
    ]))->toThrow(ValidationException::class);

    $second = $operations->recordDeliveryAttempt($worker, [
        ...$firstInput,
        'attempt_number' => 2,
        'status' => 'failed',
        'response_fingerprint_hash' => hash('sha256', 'integration-delivery-response-2'),
        'attempted_at' => now()->addSeconds(5)->toIso8601String(),
        'next_retry_at' => null,
    ]);

    expect($second['replayed'])->toBeFalse()
        ->and((int) DB::table('tenant_integration_rate_limit_windows')->value('consumed_count'))->toBe(2);

    expect(fn () => $operations->recordDeliveryAttempt($worker, [
        ...$firstInput,
        'attempt_number' => 3,
        'status' => 'failed',
        'response_fingerprint_hash' => hash('sha256', 'integration-delivery-response-3'),
        'attempted_at' => now()->addSeconds(10)->toIso8601String(),
        'next_retry_at' => null,
    ]))->toThrow(ValidationException::class);
});

it('makes secret rotation and health evidence exact-replay safe', function (): void {
    $context = runtimeTenantContext('integration-secret-health-replay');
    $maker = integrationActor($context, 'platform_super_admin');
    $approver = integrationActor($context, 'institution_owner');
    $worker = integrationActor($context, 'integration_worker');
    $operations = app(GovernedIntegrationOperations::class);
    $profile = activeIntegrationProfile($context, $operations, $maker, $approver, 'secret-health-replay');
    $rotationInput = [
        'rotation_key' => 'integration-secret-rotation-key-001',
        'secret_reference' => 'vault://integration/provider/stripe-001',
        'secret_fingerprint_hash' => hash('sha256', 'integration-secret-fingerprint'),
        'version' => 1,
        'requested_by_hash' => integrationActorHash($context, $maker),
        'rotation_evidence_checksum' => hash('sha256', 'integration-secret-evidence'),
        'activated_at' => now()->subMinute()->toIso8601String(),
        'expires_at' => now()->addMonths(6)->toIso8601String(),
    ];

    $rotation = $operations->rotateSecretReference($approver, (string) $profile->id, $rotationInput);
    $rotationReplay = $operations->rotateSecretReference($approver, (string) $profile->id, $rotationInput);

    expect((string) $rotationReplay->id)->toBe((string) $rotation->id)
        ->and(DB::table('tenant_integration_secret_references')->count())->toBe(1);

    expect(fn () => $operations->rotateSecretReference($approver, (string) $profile->id, [
        ...$rotationInput,
        'secret_fingerprint_hash' => hash('sha256', 'changed-secret-fingerprint'),
    ]))->toThrow(ValidationException::class);

    $checkedAt = now()->toIso8601String();
    $healthInput = [
        'probe_key' => 'integration-health-probe-key-001',
        'profile_id' => (string) $profile->id,
        'probe_type' => 'connectivity',
        'result' => 'healthy',
        'latency_ms' => 120,
        'evidence_checksum' => hash('sha256', 'integration-health-evidence'),
        'checked_at' => $checkedAt,
        'expires_at' => now()->addMinutes(10)->toIso8601String(),
    ];

    $health = $operations->recordHealthCheck($worker, $healthInput);
    $healthReplay = $operations->recordHealthCheck($worker, $healthInput);

    expect($health['replayed'])->toBeFalse()
        ->and($healthReplay['replayed'])->toBeTrue()
        ->and(DB::table('tenant_integration_health_checks')->count())->toBe(1);

    expect(fn () => $operations->recordHealthCheck($worker, [
        ...$healthInput,
        'latency_ms' => 121,
    ]))->toThrow(ValidationException::class);
});

it('keeps integration rows invisible after the postgres tenant scope changes', function (): void {
    $tenantA = runtimeTenantContext('integration-rls-a');
    $makerA = integrationActor($tenantA, 'platform_super_admin');
    $operations = app(GovernedIntegrationOperations::class);

    $operations->stageProfile($makerA, [
        'profile_key' => 'integration-rls-profile-key-a',
        'provider_code' => 'stripe',
        'category' => 'payments',
        'environment' => 'sandbox',
        'version' => 1,
        'capability_codes' => ['payments.capture'],
        'endpoint_origin_hash' => hash('sha256', 'integration-rls-origin-a'),
        'configuration_checksum' => hash('sha256', 'integration-rls-configuration-a'),
        'expires_at' => now()->addMonths(6)->toIso8601String(),
    ]);

    $tenantB = runtimeTenantContext('integration-rls-b');
    activateTestTenantContext($tenantB);

    expect(DB::table('tenant_integration_profiles')->count())->toBe(0)
        ->and(DB::table('tenant_integration_audit_receipts')->count())->toBe(0);

    app(PostgresTenantScope::class)->clear();
});
