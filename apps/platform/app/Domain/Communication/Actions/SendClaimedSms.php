<?php

namespace App\Domain\Communication\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Communication\Contracts\SendqonSendMaterial;
use App\Domain\Communication\Models\CommunicationCampaign;
use App\Domain\Communication\Models\CommunicationDelivery;
use App\Domain\Communication\Models\CommunicationDeliveryAttempt;
use App\Domain\Communication\Providers\SendqonSmsProfile;
use App\Domain\Communication\Providers\SendqonSmsTransport;
use App\Domain\ControlPlane\Models\AuditEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

final class SendClaimedSms
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly SendqonSmsProfile $profiles,
        private readonly SendqonSmsTransport $transport,
    ) {}

    public function execute(string $deliveryId): void
    {
        // No default credential or arbitrary destination fallback.
        if (! app()->bound(SendqonSendMaterial::class)) {
            return;
        }

        $materialResolver = app(SendqonSendMaterial::class);
        $request = DB::transaction(function () use ($deliveryId, $materialResolver): ?array {
            $delivery = CommunicationDelivery::query()->lockForUpdate()->findOrFail($deliveryId);
            if ($delivery->channel !== 'sms' || $delivery->status !== 'claimed') {
                return null;
            }
            $campaign = CommunicationCampaign::query()->lockForUpdate()->findOrFail($delivery->communication_campaign_id);
            if ($campaign->institution_id !== $this->context->institutionId()
                || $campaign->campus_id !== $this->context->campusId()
                || $campaign->status !== 'scheduled' || ! $campaign->approved_at
                || ! $campaign->approved_by || ! $campaign->requested_by
                || $campaign->approved_by === $campaign->requested_by
                || ! trim((string) $campaign->consent_basis)
                || ! in_array('sms', $campaign->channels ?? [], true)
                || ! $campaign->scheduled_for || Carbon::parse($campaign->scheduled_for)->isFuture()
                || ! $delivery->scheduled_for || Carbon::parse($delivery->scheduled_for)->isFuture()) {
                return null;
            }

            // Recheck quiet hours at the send boundary, including overnight windows.
            if ($campaign->quiet_hours_start && $campaign->quiet_hours_end) {
                $time = now($campaign->timezone)->format('H:i:s');
                $start = (string) $campaign->quiet_hours_start;
                $end = (string) $campaign->quiet_hours_end;
                if (($start < $end && $time >= $start && $time < $end)
                    || ($start > $end && ($time >= $start || $time < $end))) {
                    return null;
                }
            }

            $attempt = CommunicationDeliveryAttempt::query()
                ->where('communication_delivery_id', $deliveryId)
                ->where('provider', 'sendqon')
                ->where('status', 'claimed')
                ->lockForUpdate()->first();
            $profile = $this->profiles->resolve();
            if ($attempt === null || $profile === null
                || $attempt->provider_profile_id !== $profile['profile_id']
                || $attempt->provider_secret_reference_id !== $profile['secret_id']
                || $attempt->provider_credential_profile_id !== $profile['credential_profile_id']) {
                return null;
            }

            $checksum = hash('sha256', json_encode([
                $this->context->tenantId(), $deliveryId, $campaign->getKey(),
                $campaign->content_checksum, $campaign->template_key,
                $delivery->recipient_type, $delivery->recipient_id,
                $delivery->destination_hash, 'sms', $profile,
            ], JSON_THROW_ON_ERROR));
            if (! hash_equals((string) $attempt->request_checksum, $checksum)
                || $attempt->attempt_key !== 'sendqon:'.$checksum) {
                return null;
            }

            $material = $materialResolver->resolve($this->context->tenantId(), $deliveryId, $profile['secret_id'], $profile['credential_profile_id']);
            if ($material === null || trim($material['token']) === ''
                || ! preg_match('/^\+[1-9][0-9]{7,14}$/D', $material['to'])
                || ! hash_equals((string) $delivery->destination_hash, hash('sha256', $material['to']))
                || ! hash_equals((string) $campaign->content_checksum, hash('sha256', $material['body']))) {
                return null;
            }

            // A durable sending marker prevents a second worker submitting.
            // A crash after this point requires reconciliation, not blind resend.
            $attempt->update(['status' => 'sending', 'attempted_at' => now()]);
            $delivery->update(['status' => 'sending']);

            return ['attempt_id' => (string) $attempt->getKey(), 'key' => (string) $attempt->attempt_key,
                'actor_id' => $campaign->approved_by, 'material' => $material];
        }, attempts: 3);

        if ($request === null) {
            return;
        }

        $hash = null;
        try {
            $hash = $this->transport->submit($request['material']['token'], $request['material']['to'], $request['material']['body'], $request['key']);
        } catch (Throwable) {
            // Never persist provider exception text: it can contain PII or secrets.
        }

        DB::transaction(function () use ($deliveryId, $request, $hash): void {
            $delivery = CommunicationDelivery::query()->lockForUpdate()->findOrFail($deliveryId);
            $attempt = CommunicationDeliveryAttempt::query()->lockForUpdate()->findOrFail($request['attempt_id']);
            if ($delivery->status !== 'sending' || $attempt->status !== 'sending') {
                return;
            }

            $status = $hash === null ? 'unknown' : 'provider_accepted';
            $failure = $hash === null ? 'sendqon_outcome_unconfirmed' : null;
            $attempt->update(['status' => $status, 'provider_message_id_hash' => $hash, 'failure_code' => $failure]);
            $delivery->update(['status' => $status, 'provider_message_id_hash' => $hash, 'failure_code' => $failure]);
            AuditEvent::query()->create([
                'tenant_id' => $this->context->tenantId(),
                'actor_id' => $request['actor_id'],
                'action' => 'communications.delivery.'.$status,
                'aggregate_type' => 'communication_delivery',
                'aggregate_id' => $deliveryId,
                'after' => ['channel' => 'sms', 'status' => $status],
                'metadata' => ['provider' => 'sendqon', 'provider_message_id_hash' => $hash],
                'occurred_at' => now(),
            ]);
        }, attempts: 3);
    }
}
