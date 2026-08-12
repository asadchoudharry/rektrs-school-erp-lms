<?php

namespace App\Jobs\Communication;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Communication\Contracts\CommunicationAudienceResolver;
use App\Domain\Communication\Models\CommunicationCampaign;
use App\Domain\Communication\Models\CommunicationDelivery;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class PlanCommunicationCampaignDeliveries implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly string $tenantId,
        public readonly string $institutionId,
        public readonly ?string $campusId,
        public readonly string $campaignId,
    ) {
        $this->onQueue('communications');
    }

    public function handle(
        TenantContext $context,
        CommunicationAudienceResolver $audiences,
        PostgresTenantScope $databaseScope,
    ): void {
        $context->initialize($this->tenantId, $this->institutionId, $this->campusId);
        $databaseScope->activate($this->tenantId);

        try {
            DB::transaction(function () use ($audiences): void {
                $campaign = CommunicationCampaign::query()->lockForUpdate()->findOrFail($this->campaignId);
                if ($campaign->status !== 'scheduled') {
                    return;
                }

                foreach ($audiences->resolve($campaign) as $recipient) {
                    $channel = (string) ($recipient['channel'] ?? '');
                    $destinationHash = (string) ($recipient['destination_hash'] ?? '');
                    $recipientId = (string) ($recipient['recipient_id'] ?? '');
                    if (
                        ! in_array($channel, $campaign->channels, true)
                        || ! preg_match('/^[a-f0-9]{64}$/', $destinationHash)
                        || ! Str::isUuid($recipientId)
                    ) {
                        throw new RuntimeException('Audience resolver returned invalid delivery evidence.');
                    }

                    $scheduledFor = Carbon::parse((string) $recipient['scheduled_for']);
                    if ($scheduledFor->isBefore($campaign->scheduled_for)) {
                        throw new RuntimeException('Delivery cannot bypass the approved campaign schedule.');
                    }

                    $delivery = CommunicationDelivery::query()->firstOrCreate(
                        [
                            'communication_campaign_id' => $campaign->getKey(),
                            'recipient_type' => (string) $recipient['recipient_type'],
                            'recipient_id' => $recipientId,
                            'channel' => $channel,
                        ],
                        [
                            'destination_hash' => $destinationHash,
                            'status' => 'queued',
                            'scheduled_for' => $scheduledFor,
                        ],
                    );

                    DispatchCommunicationDelivery::dispatch(
                        $this->tenantId,
                        $this->institutionId,
                        $this->campusId,
                        $delivery->getKey(),
                    )->afterCommit();
                }
            }, attempts: 3);
        } finally {
            $databaseScope->clear();
            $context->clear();
        }
    }
}
