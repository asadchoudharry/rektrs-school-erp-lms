<?php

namespace App\Jobs\Communication;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Communication\Actions\ClaimSmsDelivery;
use App\Domain\Communication\Actions\SendClaimedSms;
use App\Domain\Communication\Contracts\CommunicationChannelAdapterRegistry;
use App\Domain\Communication\Models\CommunicationCampaign;
use App\Domain\Communication\Models\CommunicationDelivery;
use App\Domain\Communication\Models\CommunicationDeliveryAttempt;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class DispatchCommunicationDelivery implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public function __construct(
        public readonly string $tenantId,
        public readonly string $institutionId,
        public readonly ?string $campusId,
        public readonly string $deliveryId,
    ) {
        $this->onQueue('communications');
    }

    public function handle(
        TenantContext $context,
        PostgresTenantScope $databaseScope,
        ClaimSmsDelivery $claims,
    ): void {
        $context->initialize($this->tenantId, $this->institutionId, $this->campusId);
        $databaseScope->activate($this->tenantId);

        try {
            $delivery = CommunicationDelivery::query()->findOrFail($this->deliveryId);
            if ($delivery->channel === 'sms') {
                $claim = $claims->execute($this->deliveryId);
                if ($claim['delay'] > 0) {
                    $this->release($claim['delay']);
                } elseif ($claim['status'] === 'claimed' || $claim['status'] === 'unchanged') {
                    app(SendClaimedSms::class)->execute($this->deliveryId);
                }

                return;
            }

            $adapters = app(CommunicationChannelAdapterRegistry::class);
            DB::transaction(function () use ($adapters): void {
                $delivery = CommunicationDelivery::query()->lockForUpdate()->findOrFail($this->deliveryId);
                $campaign = CommunicationCampaign::query()->findOrFail($delivery->communication_campaign_id);
                if ($campaign->status !== 'scheduled') {
                    $delivery->update(['status' => 'blocked', 'failure_code' => 'campaign_not_scheduled']);

                    return;
                }
                if (! $campaign->consent_basis) {
                    $delivery->update(['status' => 'blocked', 'failure_code' => 'consent_basis_missing']);

                    return;
                }
                if ($delivery->scheduled_for?->isFuture()) {
                    $this->release(now()->diffInSeconds($delivery->scheduled_for));

                    return;
                }
                $quietHoursDelay = $this->quietHoursDelaySeconds($campaign);
                if ($quietHoursDelay > 0) {
                    $this->release($quietHoursDelay);

                    return;
                }
                if (! in_array($delivery->status, ['queued', 'retrying'], true)) {
                    return;
                }
                $attemptNumber = $this->attempts();
                $attempt = CommunicationDeliveryAttempt::query()->firstOrCreate(
                    ['attempt_key' => sprintf('%s:%d', $delivery->getKey(), $attemptNumber)],
                    [
                        'communication_delivery_id' => $delivery->getKey(),
                        'attempt_number' => $attemptNumber,
                        'provider' => $delivery->channel,
                        'request_checksum' => hash('sha256', implode('|', [
                            $campaign->content_checksum,
                            $delivery->destination_hash,
                            $delivery->channel,
                        ])),
                        'status' => 'sending',
                        'attempted_at' => now(),
                    ],
                );
                $receipt = $adapters->forChannel($delivery->channel)->deliver($delivery);
                if (
                    trim((string) ($receipt['provider'] ?? '')) === ''
                    || ! preg_match('/^[a-f0-9]{64}$/', (string) ($receipt['provider_message_id_hash'] ?? ''))
                ) {
                    throw new RuntimeException('Communication adapter returned invalid receipt evidence.');
                }
                $attempt->update([
                    'provider' => $receipt['provider'],
                    'provider_message_id_hash' => $receipt['provider_message_id_hash'],
                    'status' => 'accepted',
                ]);
                $delivery->update([
                    'status' => 'sent',
                    'provider_message_id_hash' => $receipt['provider_message_id_hash'],
                    'sent_at' => now(),
                ]);
                AuditEvent::query()->create([
                    'tenant_id' => $this->tenantId,
                    'actor_id' => $campaign->approved_by,
                    'action' => 'communications.delivery.sent',
                    'aggregate_type' => 'communication_delivery',
                    'aggregate_id' => $delivery->getKey(),
                    'after' => [
                        'channel' => $delivery->channel,
                        'status' => 'sent',
                    ],
                    'metadata' => [
                        'provider' => $receipt['provider'],
                        'provider_message_id_hash' => $receipt['provider_message_id_hash'],
                        'destination_policy' => 'hash_only',
                    ],
                    'occurred_at' => now(),
                ]);
            }, attempts: 3);
        } catch (Throwable $error) {
            CommunicationDelivery::query()->whereKey($this->deliveryId)->whereIn('status', ['queued', 'retrying'])->update([
                'status' => $this->attempts() < $this->tries ? 'retrying' : 'failed',
                'failure_code' => 'channel_delivery_failed',
            ]);
            throw $error;
        } finally {
            $databaseScope->clear();
            $context->clear();
        }
    }

    private function quietHoursDelaySeconds(CommunicationCampaign $campaign): int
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
            return $now->betweenIncluded($start, $end) ? $now->diffInSeconds($end) : 0;
        }
        if ($now->greaterThanOrEqualTo($start)) {
            return $now->diffInSeconds($end->addDay());
        }

        return $now->lessThan($end) ? $now->diffInSeconds($end) : 0;
    }
}
