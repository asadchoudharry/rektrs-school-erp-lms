<?php

namespace App\Domain\Integrations;

use App\Contracts\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class GovernedIntegrationOperations
{
    private const SENDQON_PROVIDER = 'sendqon';

    private const SENDQON_CAPABILITY = 'sms.send';

    private const SENDQON_ORIGIN = 'https://sendqon.rektrs.com';

    public function __construct(private readonly TenantContext $tenantContext) {}

    public function catalog(User $actor, array $filters): object
    {
        Gate::forUser($actor)->authorize('platform.integrations.read');

        $query = DB::table('tenant_integration_profiles')
            ->where('tenant_id', $this->tenantContext->tenantId())
            ->orderBy('category')
            ->orderBy('provider_code')
            ->orderByDesc('version');

        foreach (['category', 'environment', 'status'] as $filter) {
            if (! empty($filters[$filter])) {
                $query->where($filter, $filters[$filter]);
            }
        }

        return $query->paginate((int) ($filters['per_page'] ?? 25));
    }

    public function stageProfile(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.integrations.manage');

        if ($input['provider_code'] === self::SENDQON_PROVIDER
            && ($input['category'] !== 'communications'
                || ! in_array(self::SENDQON_CAPABILITY, $input['capability_codes'], true)
                || ! hash_equals(hash('sha256', self::SENDQON_ORIGIN), $input['endpoint_origin_hash']))) {
            throw ValidationException::withMessages([
                'provider_code' => 'Sendqon requires the communications category, SMS capability and approved origin.',
            ]);
        }

        return DB::transaction(function () use ($actor, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['profile_key']);
            $actorHash = $this->actorHash($actor);
            $capabilityCodes = $this->normalizedCodes($input['capability_codes']);
            $this->advisoryLock("integration-profile-key:{$tenantId}:{$keyHash}");

            $existing = DB::table('tenant_integration_profiles')
                ->where('tenant_id', $tenantId)
                ->where('profile_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                $replayMatches = $existing->provider_code === $input['provider_code']
                    && $existing->category === $input['category']
                    && $existing->environment === $input['environment']
                    && (int) $existing->version === (int) $input['version']
                    && $this->storedCodesMatch($existing->capability_codes, $capabilityCodes)
                    && hash_equals($existing->endpoint_origin_hash, $input['endpoint_origin_hash'])
                    && hash_equals($existing->configuration_checksum, $input['configuration_checksum'])
                    && hash_equals($existing->requested_by_hash, $actorHash)
                    && $this->sameInstant($existing->expires_at, $input['expires_at'] ?? null)
                    && $this->receiptEvidenceMatches(
                        'integration.profile.staged',
                        'integration_profile',
                        (string) $existing->id,
                        $actorHash,
                        $input['configuration_checksum'],
                    );

                if (! $replayMatches) {
                    throw ValidationException::withMessages([
                        'profile_key' => 'Integration profile replay has conflicting configuration evidence.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $this->advisoryLock("integration-profile-version:{$tenantId}:{$input['provider_code']}:{$input['environment']}");
            $latestVersion = (int) DB::table('tenant_integration_profiles')
                ->where('tenant_id', $tenantId)
                ->where('provider_code', $input['provider_code'])
                ->where('environment', $input['environment'])
                ->max('version');
            if ($input['version'] !== $latestVersion + 1) {
                throw ValidationException::withMessages([
                    'version' => 'Integration profile versions must advance monotonically without gaps.',
                ]);
            }

            $id = (string) Str::uuid7();
            DB::table('tenant_integration_profiles')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'profile_key_hash' => $keyHash,
                'provider_code' => $input['provider_code'],
                'category' => $input['category'],
                'environment' => $input['environment'],
                'version' => $input['version'],
                'capability_codes' => json_encode($capabilityCodes, JSON_THROW_ON_ERROR),
                'endpoint_origin_hash' => $input['endpoint_origin_hash'],
                'configuration_checksum' => $input['configuration_checksum'],
                'requested_by_hash' => $actorHash,
                'status' => 'pending_approval',
                'expires_at' => $input['expires_at'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'integration.profile.staged', 'integration_profile', $id, $input['configuration_checksum']);

            return [
                'data' => DB::table('tenant_integration_profiles')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }

    public function approveProfile(User $actor, string $profileId, array $input): object
    {
        Gate::forUser($actor)->authorize('platform.integrations.approve');

        return DB::transaction(function () use ($actor, $profileId, $input): object {
            $tenantId = $this->tenantContext->tenantId();
            $this->advisoryLock("integration-profile-approval:{$tenantId}:{$profileId}");
            $profile = DB::table('tenant_integration_profiles')
                ->where('tenant_id', $tenantId)
                ->where('id', $profileId)
                ->lockForUpdate()
                ->firstOrFail();
            $actorHash = $this->actorHash($actor);

            if (in_array($profile->status, ['active', 'superseded'], true)) {
                if (is_string($profile->approved_by_hash)
                    && hash_equals($profile->approved_by_hash, $actorHash)
                    && hash_equals($profile->configuration_checksum, $input['configuration_checksum'])
                    && $this->sameInstant($profile->active_from, $input['active_from'])
                    && $this->receiptEvidenceMatches(
                        'integration.profile.approved',
                        'integration_profile',
                        $profileId,
                        $actorHash,
                        $input['approval_evidence_checksum'],
                    )) {
                    return $profile;
                }

                throw ValidationException::withMessages([
                    'profile' => 'Profile approval replay has conflicting actor, configuration or activation evidence.',
                ]);
            }

            if ($profile->status !== 'pending_approval'
                || hash_equals($profile->requested_by_hash, $actorHash)
                || ! hash_equals($profile->configuration_checksum, $input['configuration_checksum'])) {
                throw ValidationException::withMessages([
                    'profile' => 'Profile activation requires exact pending evidence and a different authorized approver.',
                ]);
            }

            DB::table('tenant_integration_profiles')
                ->where('tenant_id', $tenantId)
                ->where('provider_code', $profile->provider_code)
                ->where('environment', $profile->environment)
                ->where('status', 'active')
                ->update(['status' => 'superseded', 'updated_at' => now()]);

            DB::table('tenant_integration_profiles')
                ->where('tenant_id', $tenantId)
                ->where('id', $profileId)
                ->update([
                    'approved_by_hash' => $actorHash,
                    'status' => 'active',
                    'active_from' => $input['active_from'],
                    'updated_at' => now(),
                ]);
            $this->receipt($actor, 'integration.profile.approved', 'integration_profile', $profileId, $input['approval_evidence_checksum']);

            return DB::table('tenant_integration_profiles')->where('id', $profileId)->first();
        }, attempts: 3);
    }

    public function rotateSecretReference(User $actor, string $profileId, array $input): object
    {
        Gate::forUser($actor)->authorize('platform.integrations.secrets.rotate');

        return DB::transaction(function () use ($actor, $profileId, $input): object {
            $tenantId = $this->tenantContext->tenantId();
            $actorHash = $this->actorHash($actor);
            $keyHash = $this->hash($input['rotation_key']);
            $this->advisoryLock("integration-secret-key:{$tenantId}:{$keyHash}");

            $existing = DB::table('tenant_integration_secret_references')
                ->where('tenant_id', $tenantId)
                ->where('rotation_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                $replayMatches = (string) $existing->profile_id === $profileId
                    && $existing->secret_reference === $input['secret_reference']
                    && hash_equals($existing->secret_fingerprint_hash, $input['secret_fingerprint_hash'])
                    && (int) $existing->version === (int) $input['version']
                    && hash_equals($existing->requested_by_hash, $input['requested_by_hash'])
                    && hash_equals($existing->approved_by_hash, $actorHash)
                    && hash_equals($existing->rotation_evidence_checksum, $input['rotation_evidence_checksum'])
                    && $this->sameInstant($existing->activated_at, $input['activated_at'])
                    && $this->sameInstant($existing->expires_at, $input['expires_at']);

                if (! $replayMatches) {
                    throw ValidationException::withMessages([
                        'rotation_key' => 'Secret-rotation replay has conflicting profile, credential or lifecycle evidence.',
                    ]);
                }

                return $existing;
            }

            $profile = $this->activeProfile($profileId);
            if (hash_equals($input['requested_by_hash'], $actorHash)) {
                throw ValidationException::withMessages([
                    'requested_by_hash' => 'Secret rotation request and approval require different actors.',
                ]);
            }
            if (Carbon::parse($input['expires_at'])->greaterThan(Carbon::parse($input['activated_at'])->addYear())) {
                throw ValidationException::withMessages([
                    'expires_at' => 'Secret reference validity cannot exceed one year.',
                ]);
            }

            $this->advisoryLock("integration-secret-version:{$tenantId}:{$profile->id}");
            $currentVersion = (int) DB::table('tenant_integration_secret_references')
                ->where('tenant_id', $tenantId)
                ->where('profile_id', $profile->id)
                ->max('version');
            if ($input['version'] !== $currentVersion + 1) {
                throw ValidationException::withMessages([
                    'version' => 'Secret-reference versions must advance monotonically without gaps.',
                ]);
            }

            DB::table('tenant_integration_secret_references')
                ->where('tenant_id', $tenantId)
                ->where('profile_id', $profile->id)
                ->where('status', 'active')
                ->update(['status' => 'revoked', 'revoked_at' => now(), 'updated_at' => now()]);

            $id = (string) Str::uuid7();
            DB::table('tenant_integration_secret_references')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'profile_id' => $profile->id,
                'rotation_key_hash' => $keyHash,
                'secret_reference' => $input['secret_reference'],
                'secret_fingerprint_hash' => $input['secret_fingerprint_hash'],
                'version' => $input['version'],
                'status' => 'active',
                'requested_by_hash' => $input['requested_by_hash'],
                'approved_by_hash' => $actorHash,
                'rotation_evidence_checksum' => $input['rotation_evidence_checksum'],
                'activated_at' => $input['activated_at'],
                'expires_at' => $input['expires_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'integration.secret_reference.rotated', 'integration_profile', $profileId, $input['rotation_evidence_checksum']);

            return DB::table('tenant_integration_secret_references')->where('id', $id)->first();
        }, attempts: 3);
    }

    public function issueServiceAccount(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.integrations.service_accounts.issue');

        return DB::transaction(function () use ($actor, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $actorHash = $this->actorHash($actor);
            $keyHash = $this->hash($input['account_key']);
            $scopeCodes = $this->normalizedCodes($input['scope_codes']);
            $this->advisoryLock("integration-service-account-key:{$tenantId}:{$keyHash}");

            $existing = DB::table('tenant_integration_service_accounts')
                ->where('tenant_id', $tenantId)
                ->where('account_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                $replayMatches = (string) $existing->profile_id === (string) $input['profile_id']
                    && hash_equals($existing->subject_reference_hash, $input['subject_reference_hash'])
                    && $this->storedCodesMatch($existing->scope_codes, $scopeCodes)
                    && hash_equals($existing->credential_fingerprint_hash, $input['credential_fingerprint_hash'])
                    && $existing->credential_secret_reference === $input['credential_secret_reference']
                    && (int) $existing->rate_limit_per_minute === (int) $input['rate_limit_per_minute']
                    && hash_equals($existing->requested_by_hash, $input['requested_by_hash'])
                    && hash_equals($existing->approved_by_hash, $actorHash)
                    && $this->sameInstant($existing->issued_at, $input['issued_at'])
                    && $this->sameInstant($existing->expires_at, $input['expires_at']);

                if (! $replayMatches) {
                    throw ValidationException::withMessages([
                        'account_key' => 'Service-account replay has conflicting credential evidence.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $profile = $this->activeProfile($input['profile_id']);
            if (hash_equals($input['requested_by_hash'], $actorHash)
                || Carbon::parse($input['expires_at'])->greaterThan(Carbon::parse($input['issued_at'])->addDays(90))) {
                throw ValidationException::withMessages([
                    'service_account' => 'Service accounts require a separate approver and expire within 90 days.',
                ]);
            }

            $id = (string) Str::uuid7();
            DB::table('tenant_integration_service_accounts')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'profile_id' => $profile->id,
                'account_key_hash' => $keyHash,
                'subject_reference_hash' => $input['subject_reference_hash'],
                'scope_codes' => json_encode($scopeCodes, JSON_THROW_ON_ERROR),
                'credential_fingerprint_hash' => $input['credential_fingerprint_hash'],
                'credential_secret_reference' => $input['credential_secret_reference'],
                'rate_limit_per_minute' => $input['rate_limit_per_minute'],
                'status' => 'active',
                'requested_by_hash' => $input['requested_by_hash'],
                'approved_by_hash' => $actorHash,
                'issued_at' => $input['issued_at'],
                'expires_at' => $input['expires_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'integration.service_account.issued', 'integration_profile', $profile->id, $input['credential_fingerprint_hash']);

            return ['data' => DB::table('tenant_integration_service_accounts')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function ingestWebhook(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.integrations.webhooks.ingest');

        return DB::transaction(function () use ($actor, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $eventHash = $this->hash($input['provider_event_id']);
            $trusted = (bool) $input['signature_valid'] && (bool) $input['timestamp_fresh'];
            $quarantineReason = $trusted ? null : ($input['quarantine_reason_code'] ?? 'untrusted_evidence');
            $this->advisoryLock("integration-webhook-event:{$tenantId}:{$input['profile_id']}:{$eventHash}");

            $existing = DB::table('tenant_integration_webhook_events')
                ->where('tenant_id', $tenantId)
                ->where('profile_id', $input['profile_id'])
                ->where('provider_event_hash', $eventHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                $replayMatches = $existing->event_type === $input['event_type']
                    && hash_equals($existing->payload_checksum, $input['payload_checksum'])
                    && hash_equals($existing->signature_fingerprint_hash, $input['signature_fingerprint_hash'])
                    && (bool) $existing->signature_valid === (bool) $input['signature_valid']
                    && (bool) $existing->timestamp_fresh === (bool) $input['timestamp_fresh']
                    && $this->nullableStringMatches($existing->quarantine_reason_code, $quarantineReason)
                    && $this->sameInstant($existing->provider_occurred_at, $input['provider_occurred_at']);

                if (! $replayMatches) {
                    throw ValidationException::withMessages([
                        'provider_event_id' => 'Webhook replay has conflicting payload evidence or trust metadata.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $profile = $this->activeProfile($input['profile_id']);
            $id = (string) Str::uuid7();
            DB::table('tenant_integration_webhook_events')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'profile_id' => $profile->id,
                'provider_event_hash' => $eventHash,
                'event_type' => $input['event_type'],
                'payload_checksum' => $input['payload_checksum'],
                'signature_fingerprint_hash' => $input['signature_fingerprint_hash'],
                'signature_valid' => $input['signature_valid'],
                'timestamp_fresh' => $input['timestamp_fresh'],
                'quarantine_reason_code' => $quarantineReason,
                'status' => $trusted ? 'verified_pending' : 'quarantined',
                'provider_occurred_at' => $input['provider_occurred_at'],
                'received_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'integration.webhook.received', 'integration_webhook', $id, $input['payload_checksum']);

            return ['data' => DB::table('tenant_integration_webhook_events')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function releaseWebhook(User $actor, string $eventId, array $input): object
    {
        Gate::forUser($actor)->authorize('platform.integrations.webhooks.release');

        return DB::transaction(function () use ($actor, $eventId, $input): object {
            $tenantId = $this->tenantContext->tenantId();
            $this->advisoryLock("integration-webhook-release:{$tenantId}:{$eventId}");
            $event = DB::table('tenant_integration_webhook_events')
                ->where('tenant_id', $tenantId)
                ->where('id', $eventId)
                ->lockForUpdate()
                ->firstOrFail();
            $actorHash = $this->actorHash($actor);
            $receivedReceipt = DB::table('tenant_integration_audit_receipts')
                ->where('tenant_id', $tenantId)
                ->where('event_type', 'integration.webhook.received')
                ->where('aggregate_type', 'integration_webhook')
                ->where('aggregate_id', $eventId)
                ->where('evidence_checksum', $event->payload_checksum)
                ->orderBy('occurred_at')
                ->first();
            $receivedByMatches = $receivedReceipt !== null
                && hash_equals((string) $receivedReceipt->actor_hash, $input['received_by_hash']);

            if ($event->status === 'released') {
                if ($receivedByMatches
                    && is_string($event->released_by_hash)
                    && hash_equals($event->released_by_hash, $actorHash)
                    && hash_equals($event->payload_checksum, $input['payload_checksum'])
                    && $this->sameInstant($event->released_at, $input['released_at'])
                    && $this->receiptEvidenceMatches(
                        'integration.webhook.released',
                        'integration_webhook',
                        $eventId,
                        $actorHash,
                        $input['release_evidence_checksum'],
                    )) {
                    return $event;
                }

                throw ValidationException::withMessages([
                    'event' => 'Webhook release replay has conflicting actor, payload or release evidence.',
                ]);
            }

            if (! $event->signature_valid
                || ! $event->timestamp_fresh
                || ! in_array($event->status, ['verified_pending', 'quarantined'], true)
                || ! hash_equals($event->payload_checksum, $input['payload_checksum'])
                || ! $receivedByMatches
                || hash_equals($input['received_by_hash'], $actorHash)
                || $event->replay_count >= 3) {
                throw ValidationException::withMessages([
                    'event' => 'Webhook release requires trusted exact evidence, actor separation and a bounded replay count.',
                ]);
            }

            DB::table('tenant_integration_webhook_events')
                ->where('tenant_id', $tenantId)
                ->where('id', $eventId)
                ->update([
                    'status' => 'released',
                    'replay_count' => ((int) $event->replay_count) + 1,
                    'released_at' => $input['released_at'],
                    'released_by_hash' => $actorHash,
                    'updated_at' => now(),
                ]);
            $this->receipt($actor, 'integration.webhook.released', 'integration_webhook', $eventId, $input['release_evidence_checksum']);

            return DB::table('tenant_integration_webhook_events')->where('id', $eventId)->first();
        }, attempts: 3);
    }

    public function recordDeliveryAttempt(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.integrations.deliveries.record');

        return DB::transaction(function () use ($actor, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['delivery_key']);
            $deliveryEvidence = $this->deliveryEvidenceChecksum($input);
            $this->advisoryLock("integration-delivery-key:{$tenantId}:{$keyHash}");

            $sameAttempt = DB::table('tenant_integration_delivery_attempts')
                ->where('tenant_id', $tenantId)
                ->where('delivery_key_hash', $keyHash)
                ->where('attempt_number', $input['attempt_number'])
                ->lockForUpdate()
                ->first();
            if ($sameAttempt) {
                $replayMatches = (string) $sameAttempt->profile_id === (string) $input['profile_id']
                    && $sameAttempt->operation_code === $input['operation_code']
                    && hash_equals($sameAttempt->request_checksum, $input['request_checksum'])
                    && $sameAttempt->status === $input['status']
                    && $this->nullableIntMatches($sameAttempt->response_status_code, $input['response_status_code'] ?? null)
                    && $this->nullableStringMatches($sameAttempt->response_fingerprint_hash, $input['response_fingerprint_hash'] ?? null)
                    && $this->nullableStringMatches($sameAttempt->failure_code, $input['failure_code'] ?? null)
                    && $this->sameInstant($sameAttempt->attempted_at, $input['attempted_at'])
                    && $this->sameInstant($sameAttempt->next_retry_at, $input['next_retry_at'] ?? null)
                    && $this->receiptEvidenceMatches(
                        'integration.delivery.attempted',
                        'integration_delivery',
                        (string) $sameAttempt->id,
                        null,
                        $deliveryEvidence,
                    );

                if (! $replayMatches) {
                    throw ValidationException::withMessages([
                        'delivery_key' => 'Delivery replay has conflicting request evidence.',
                    ]);
                }

                return ['data' => $sameAttempt, 'replayed' => true];
            }

            $lastAttempt = DB::table('tenant_integration_delivery_attempts')
                ->where('tenant_id', $tenantId)
                ->where('delivery_key_hash', $keyHash)
                ->orderByDesc('attempt_number')
                ->lockForUpdate()
                ->first();
            if ($lastAttempt
                && ((string) $lastAttempt->profile_id !== (string) $input['profile_id']
                    || $lastAttempt->operation_code !== $input['operation_code']
                    || ! hash_equals($lastAttempt->request_checksum, $input['request_checksum']))) {
                throw ValidationException::withMessages([
                    'delivery_key' => 'Delivery replay has conflicting request evidence.',
                ]);
            }
            if ($lastAttempt && in_array($lastAttempt->status, ['succeeded', 'dead_lettered'], true)) {
                throw ValidationException::withMessages([
                    'attempt_number' => 'Delivery attempts must advance monotonically, remain retry-bounded and carry retry time.',
                ]);
            }
            if ($input['attempt_number'] !== (($lastAttempt?->attempt_number ?? 0) + 1)
                || $input['attempt_number'] > 5
                || ($input['status'] === 'retry_scheduled' && empty($input['next_retry_at']))) {
                throw ValidationException::withMessages([
                    'attempt_number' => 'Delivery attempts must advance monotonically, remain retry-bounded and carry retry time.',
                ]);
            }

            $profile = $this->activeProfile($input['profile_id']);
            $serverRateLimit = $this->serviceAccountRateLimit(
                (string) $profile->id,
                $input['subject_reference_hash'],
            );
            if ($serverRateLimit === null || $serverRateLimit !== (int) $input['rate_limit_per_minute']) {
                throw ValidationException::withMessages([
                    'rate_limit' => 'Server-owned integration rate limit must match an active scoped service account.',
                ]);
            }
            $this->consumeRateLimit(
                (string) $profile->id,
                $input['subject_reference_hash'],
                $input['operation_code'],
                $serverRateLimit,
            );

            $id = (string) Str::uuid7();
            DB::table('tenant_integration_delivery_attempts')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'profile_id' => $profile->id,
                'delivery_key_hash' => $keyHash,
                'operation_code' => $input['operation_code'],
                'request_checksum' => $input['request_checksum'],
                'attempt_number' => $input['attempt_number'],
                'status' => $input['status'],
                'response_status_code' => $input['response_status_code'] ?? null,
                'response_fingerprint_hash' => $input['response_fingerprint_hash'] ?? null,
                'failure_code' => $input['failure_code'] ?? null,
                'attempted_at' => $input['attempted_at'],
                'next_retry_at' => $input['next_retry_at'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'integration.delivery.attempted', 'integration_delivery', $id, $deliveryEvidence);

            return ['data' => DB::table('tenant_integration_delivery_attempts')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function recordHealthCheck(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.integrations.health.record');

        return DB::transaction(function () use ($actor, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['probe_key']);
            $this->advisoryLock("integration-health-key:{$tenantId}:{$keyHash}");

            $existing = DB::table('tenant_integration_health_checks')
                ->where('tenant_id', $tenantId)
                ->where('probe_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                $replayMatches = (string) $existing->profile_id === (string) $input['profile_id']
                    && $existing->probe_type === $input['probe_type']
                    && $existing->result === $input['result']
                    && $this->nullableIntMatches($existing->latency_ms, $input['latency_ms'] ?? null)
                    && hash_equals($existing->evidence_checksum, $input['evidence_checksum'])
                    && $this->sameInstant($existing->checked_at, $input['checked_at'])
                    && $this->sameInstant($existing->expires_at, $input['expires_at']);

                if (! $replayMatches) {
                    throw ValidationException::withMessages([
                        'probe_key' => 'Health-check replay has conflicting evidence.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $profile = $this->activeProfile($input['profile_id']);
            if (Carbon::parse($input['expires_at'])->greaterThan(Carbon::parse($input['checked_at'])->addMinutes(15))) {
                throw ValidationException::withMessages([
                    'expires_at' => 'Provider health evidence must expire within 15 minutes.',
                ]);
            }

            $id = (string) Str::uuid7();
            DB::table('tenant_integration_health_checks')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'profile_id' => $profile->id,
                'probe_key_hash' => $keyHash,
                'probe_type' => $input['probe_type'],
                'result' => $input['result'],
                'latency_ms' => $input['latency_ms'] ?? null,
                'evidence_checksum' => $input['evidence_checksum'],
                'checked_at' => $input['checked_at'],
                'expires_at' => $input['expires_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'integration.health.recorded', 'integration_profile', $profile->id, $input['evidence_checksum']);

            return ['data' => DB::table('tenant_integration_health_checks')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function reconcile(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.integrations.reconcile');

        return DB::transaction(function () use ($actor, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['run_key']);
            $actorHash = $this->actorHash($actor);
            $this->advisoryLock("integration-reconciliation-key:{$tenantId}:{$keyHash}");
            $existing = DB::table('tenant_integration_reconciliations')
                ->where('tenant_id', $tenantId)
                ->where('run_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                $replayMatches = (int) $existing->profile_count === (int) $input['profile_count']
                    && (int) $existing->active_profile_count === (int) $input['active_profile_count']
                    && (int) $existing->secret_reference_count === (int) $input['secret_reference_count']
                    && (int) $existing->service_account_count === (int) $input['service_account_count']
                    && (int) $existing->webhook_event_count === (int) $input['webhook_event_count']
                    && (int) $existing->delivery_attempt_count === (int) $input['delivery_attempt_count']
                    && (int) $existing->health_check_count === (int) $input['health_check_count']
                    && (int) $existing->control_count === (int) $input['control_count']
                    && (int) $existing->passed_control_count === (int) $input['passed_control_count']
                    && (int) $existing->blocking_item_count === (int) $input['blocking_item_count']
                    && hash_equals($existing->profile_control_checksum, $input['profile_control_checksum'])
                    && hash_equals($existing->event_control_checksum, $input['event_control_checksum'])
                    && hash_equals($existing->delivery_control_checksum, $input['delivery_control_checksum'])
                    && hash_equals($existing->report_checksum, $input['report_checksum'])
                    && hash_equals($existing->reconciled_by_hash, $actorHash)
                    && $this->sameInstant($existing->reconciled_at, $input['reconciled_at']);

                if (! $replayMatches) {
                    throw ValidationException::withMessages([
                        'run_key' => 'Integration reconciliation replay has conflicting evidence.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $exact = $input['control_count'] === $input['passed_control_count']
                && $input['blocking_item_count'] === 0;
            $id = (string) Str::uuid7();
            DB::table('tenant_integration_reconciliations')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'run_key_hash' => $keyHash,
                'profile_count' => $input['profile_count'],
                'active_profile_count' => $input['active_profile_count'],
                'secret_reference_count' => $input['secret_reference_count'],
                'service_account_count' => $input['service_account_count'],
                'webhook_event_count' => $input['webhook_event_count'],
                'delivery_attempt_count' => $input['delivery_attempt_count'],
                'health_check_count' => $input['health_check_count'],
                'control_count' => $input['control_count'],
                'passed_control_count' => $input['passed_control_count'],
                'blocking_item_count' => $input['blocking_item_count'],
                'profile_control_checksum' => $input['profile_control_checksum'],
                'event_control_checksum' => $input['event_control_checksum'],
                'delivery_control_checksum' => $input['delivery_control_checksum'],
                'report_checksum' => $input['report_checksum'],
                'status' => $exact ? 'passed' : 'blocked',
                'reconciled_by_hash' => $actorHash,
                'reconciled_at' => $input['reconciled_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'integration.reconciliation.recorded', 'integration_reconciliation', $id, $input['report_checksum']);

            return ['data' => DB::table('tenant_integration_reconciliations')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    private function activeProfile(string $profileId): object
    {
        $profile = DB::table('tenant_integration_profiles')
            ->where('tenant_id', $this->tenantContext->tenantId())
            ->where('id', $profileId)
            ->lockForUpdate()
            ->firstOrFail();

        if ($profile->status !== 'active'
            || ($profile->active_from && Carbon::parse($profile->active_from)->isFuture())
            || ($profile->expires_at && Carbon::parse($profile->expires_at)->isPast())) {
            throw ValidationException::withMessages([
                'profile_id' => 'Integration operations require an active, effective and unexpired profile.',
            ]);
        }

        return $profile;
    }

    private function serviceAccountRateLimit(string $profileId, string $subjectHash): ?int
    {
        $rateLimit = DB::table('tenant_integration_service_accounts')
            ->where('tenant_id', $this->tenantContext->tenantId())
            ->where('profile_id', $profileId)
            ->where('subject_reference_hash', $subjectHash)
            ->where('status', 'active')
            ->whereNull('revoked_at')
            ->where('issued_at', '<=', now())
            ->where('expires_at', '>', now())
            ->min('rate_limit_per_minute');

        return $rateLimit === null ? null : (int) $rateLimit;
    }

    private function consumeRateLimit(string $profileId, string $subjectHash, string $operationCode, int $limit): void
    {
        $tenantId = $this->tenantContext->tenantId();
        $startedAt = now()->startOfMinute();
        $this->advisoryLock(
            "integration-rate-window:{$tenantId}:{$profileId}:{$subjectHash}:{$operationCode}:{$startedAt->toISOString()}",
        );
        $window = DB::table('tenant_integration_rate_limit_windows')
            ->where('tenant_id', $tenantId)
            ->where('profile_id', $profileId)
            ->where('subject_reference_hash', $subjectHash)
            ->where('operation_code', $operationCode)
            ->where('window_started_at', $startedAt)
            ->lockForUpdate()
            ->first();

        if ($window && (int) $window->limit_count !== $limit) {
            throw ValidationException::withMessages([
                'rate_limit' => 'Server-owned integration rate limit evidence conflicts with the active service account.',
            ]);
        }
        if ($window && (int) $window->consumed_count >= (int) $window->limit_count) {
            throw ValidationException::withMessages([
                'rate_limit' => 'Server-owned integration rate limit is exhausted for this window.',
            ]);
        }

        if ($window) {
            DB::table('tenant_integration_rate_limit_windows')->where('id', $window->id)->update([
                'consumed_count' => ((int) $window->consumed_count) + 1,
                'updated_at' => now(),
            ]);

            return;
        }

        DB::table('tenant_integration_rate_limit_windows')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $tenantId,
            'profile_id' => $profileId,
            'subject_reference_hash' => $subjectHash,
            'operation_code' => $operationCode,
            'window_started_at' => $startedAt,
            'window_ends_at' => $startedAt->copy()->addMinute(),
            'limit_count' => $limit,
            'consumed_count' => 1,
            'updated_at' => now(),
        ]);
    }

    private function advisoryLock(string $key): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$key]);
        }
    }

    /**
     * @param  array<array-key, mixed>  $codes
     * @return list<string>
     */
    private function normalizedCodes(array $codes): array
    {
        $normalized = array_values(array_unique(array_map('strval', $codes)));
        sort($normalized, SORT_STRING);

        return $normalized;
    }

    /** @param list<string> $requested */
    private function storedCodesMatch(mixed $stored, array $requested): bool
    {
        $storedCodes = is_string($stored) ? json_decode($stored, true, flags: JSON_THROW_ON_ERROR) : $stored;

        return is_array($storedCodes)
            && $this->normalizedCodes($storedCodes) === $this->normalizedCodes($requested);
    }

    private function sameInstant(mixed $stored, mixed $requested): bool
    {
        if ($stored === null || $requested === null) {
            return $stored === null && $requested === null;
        }

        return Carbon::parse((string) $stored)->equalTo(Carbon::parse((string) $requested));
    }

    private function nullableStringMatches(mixed $stored, mixed $requested): bool
    {
        if ($stored === null || $requested === null) {
            return $stored === null && $requested === null;
        }

        return hash_equals((string) $stored, (string) $requested);
    }

    private function nullableIntMatches(mixed $stored, mixed $requested): bool
    {
        if ($stored === null || $requested === null) {
            return $stored === null && $requested === null;
        }

        return (int) $stored === (int) $requested;
    }

    /** @param array<string, mixed> $input */
    private function deliveryEvidenceChecksum(array $input): string
    {
        return hash('sha256', json_encode([
            'profile_id' => (string) $input['profile_id'],
            'subject_reference_hash' => (string) $input['subject_reference_hash'],
            'operation_code' => (string) $input['operation_code'],
            'request_checksum' => (string) $input['request_checksum'],
            'attempt_number' => (int) $input['attempt_number'],
            'rate_limit_per_minute' => (int) $input['rate_limit_per_minute'],
            'status' => (string) $input['status'],
            'response_status_code' => $input['response_status_code'] ?? null,
            'response_fingerprint_hash' => $input['response_fingerprint_hash'] ?? null,
            'failure_code' => $input['failure_code'] ?? null,
            'attempted_at' => Carbon::parse($input['attempted_at'])->utc()->toISOString(),
            'next_retry_at' => empty($input['next_retry_at'])
                ? null
                : Carbon::parse($input['next_retry_at'])->utc()->toISOString(),
        ], JSON_THROW_ON_ERROR));
    }

    private function receiptEvidenceMatches(
        string $eventType,
        string $aggregateType,
        string $aggregateId,
        ?string $actorHash,
        string $checksum,
    ): bool {
        $query = DB::table('tenant_integration_audit_receipts')
            ->where('tenant_id', $this->tenantContext->tenantId())
            ->where('event_type', $eventType)
            ->where('aggregate_type', $aggregateType)
            ->where('aggregate_id', $aggregateId)
            ->where('evidence_checksum', $checksum);

        if ($actorHash !== null) {
            $query->where('actor_hash', $actorHash);
        }

        return $query->exists();
    }

    private function receipt(User $actor, string $eventType, string $aggregateType, string $aggregateId, string $checksum): void
    {
        DB::table('tenant_integration_audit_receipts')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $this->tenantContext->tenantId(),
            'event_type' => $eventType,
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'actor_hash' => $this->actorHash($actor),
            'evidence_checksum' => $checksum,
            'occurred_at' => now(),
            'created_at' => now(),
        ]);
    }

    private function actorHash(User $actor): string
    {
        return hash('sha256', $this->tenantContext->tenantId().'|'.$actor->getAuthIdentifier());
    }

    private function hash(string $value): string
    {
        return hash('sha256', $this->tenantContext->tenantId().'|'.$value);
    }
}
