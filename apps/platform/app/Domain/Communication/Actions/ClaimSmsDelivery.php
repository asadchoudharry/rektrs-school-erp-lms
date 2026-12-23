<?php

namespace App\Domain\Communication\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Communication\Models\CommunicationCampaign;
use App\Domain\Communication\Models\CommunicationDelivery;
use App\Domain\Communication\Models\CommunicationDeliveryAttempt;
use App\Domain\Communication\Providers\SendqonSmsProfile;
use Illuminate\Support\Facades\DB;

final class ClaimSmsDelivery
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly SendqonSmsProfile $profiles,
    ) {}

    /** @return array{status: string, delay: int} */
    public function execute(string $deliveryId): array
    {
        return DB::transaction(function () use ($deliveryId): array {
            $delivery = CommunicationDelivery::query()->lockForUpdate()->findOrFail($deliveryId);
            $campaign = CommunicationCampaign::query()->lockForUpdate()->findOrFail($delivery->communication_campaign_id);

            if ($campaign->institution_id !== $this->context->institutionId()
                || $campaign->campus_id !== $this->context->campusId()
                || $delivery->channel !== 'sms') {
                return ['status' => 'out_of_scope', 'delay' => 0];
            }

            if (! in_array($delivery->status, ['queued', 'retrying'], true)) {
                return ['status' => 'unchanged', 'delay' => 0];
            }

            if ($campaign->status !== 'scheduled' || ! $campaign->approved_at
                || ! $campaign->approved_by || ! $campaign->requested_by
                || $campaign->approved_by === $campaign->requested_by
                || ! in_array('sms', $campaign->channels ?? [], true)) {
                return $this->block($delivery, 'campaign_not_approved');
            }

            if (! trim((string) $campaign->consent_basis)) {
                return $this->block($delivery, 'consent_basis_missing');
            }

            if (! $campaign->scheduled_for || ! $delivery->scheduled_for
                || ! $delivery->recipient_id
                || ! preg_match('/^[a-f0-9]{64}$/D', (string) $delivery->destination_hash)
                || ! preg_match('/^[a-f0-9]{64}$/D', (string) $campaign->content_checksum)) {
                return $this->block($delivery, 'delivery_evidence_invalid');
            }

            $delay = max(
                0,
                (int) ceil(now()->diffInSeconds($campaign->scheduled_for, false)),
                (int) ceil(now()->diffInSeconds($delivery->scheduled_for, false)),
                $this->quietHoursDelay($campaign),
            );
            if ($delay > 0) {
                return ['status' => 'deferred', 'delay' => $delay];
            }

            // Never claim a legacy attempted send: its outcome could be ambiguous.
            if (CommunicationDeliveryAttempt::query()->where('communication_delivery_id', $deliveryId)->exists()) {
                return ['status' => 'reconciliation_required', 'delay' => 0];
            }

            $profile = $this->profiles->resolve();
            if ($profile === null) {
                return ['status' => 'provider_unavailable', 'delay' => 0];
            }

            $checksum = hash('sha256', json_encode([
                $this->context->tenantId(),
                $deliveryId,
                $campaign->getKey(),
                $campaign->content_checksum,
                $campaign->template_key,
                $delivery->recipient_type,
                $delivery->recipient_id,
                $delivery->destination_hash,
                'sms',
                $profile,
            ], JSON_THROW_ON_ERROR));

            CommunicationDeliveryAttempt::query()->create([
                'communication_delivery_id' => $deliveryId,
                'attempt_key' => 'sendqon:'.$checksum,
                'attempt_number' => 1,
                'provider' => SendqonSmsProfile::CODE,
                'request_checksum' => $checksum,
                'status' => 'claimed',
                'attempted_at' => now(),
                'provider_profile_id' => $profile['profile_id'],
                'provider_secret_reference_id' => $profile['secret_id'],
                'provider_credential_profile_id' => $profile['credential_profile_id'],
            ]);

            $delivery->update(['status' => 'claimed', 'failure_code' => null]);

            return ['status' => 'claimed', 'delay' => 0];
        }, attempts: 3);
    }

    /** @return array{status: string, delay: int} */
    private function block(CommunicationDelivery $delivery, string $code): array
    {
        $delivery->update(['status' => 'blocked', 'failure_code' => $code]);

        return ['status' => 'blocked', 'delay' => 0];
    }

    private function quietHoursDelay(CommunicationCampaign $campaign): int
    {
        if (! $campaign->quiet_hours_start || ! $campaign->quiet_hours_end) {
            return 0;
        }

        $now = now($campaign->timezone);
        [$startHour, $startMinute] = array_map('intval', explode(':', $campaign->quiet_hours_start));
        [$endHour, $endMinute] = array_map('intval', explode(':', $campaign->quiet_hours_end));
        $start = $now->copy()->setTime($startHour, $startMinute);
        $end = $now->copy()->setTime($endHour, $endMinute);
        if ($start->equalTo($end)) {
            return 0;
        }
        if ($start->lessThan($end)) {
            return $now->greaterThanOrEqualTo($start) && $now->lessThan($end)
                ? (int) ceil($now->diffInSeconds($end)) : 0;
        }
        if ($now->greaterThanOrEqualTo($start)) {
            return (int) ceil($now->diffInSeconds($end->addDay()));
        }

        return $now->lessThan($end) ? (int) ceil($now->diffInSeconds($end)) : 0;
    }
}
