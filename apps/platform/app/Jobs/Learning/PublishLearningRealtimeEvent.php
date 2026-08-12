<?php

namespace App\Jobs\Learning;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Learning\Contracts\LearningRealtimePublisher;
use App\Domain\Learning\Models\LearningRealtimeEvent;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class PublishLearningRealtimeEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public function __construct(
        public readonly string $tenantId,
        public readonly string $institutionId,
        public readonly ?string $campusId,
        public readonly string $eventId,
    ) {
        $this->onQueue('learning-realtime');
    }

    public function handle(
        TenantContext $context,
        PostgresTenantScope $databaseScope,
        LearningRealtimePublisher $publisher,
    ): void
    {
        $context->initialize($this->tenantId, $this->institutionId, $this->campusId);
        $databaseScope->activate($this->tenantId);

        try {
            DB::transaction(function () use ($publisher): void {
                $event = LearningRealtimeEvent::query()->lockForUpdate()->findOrFail($this->eventId);
                if ($event->expires_at?->isPast()) {
                    $event->update(['status' => 'expired']);
                    return;
                }
                if (! in_array($event->status, ['queued', 'retrying'], true)) {
                    return;
                }
                $receipt = $publisher->publish($event);
                if (! preg_match('/^[a-f0-9]{64}$/', (string) ($receipt['provider_receipt_hash'] ?? ''))) {
                    throw new RuntimeException('Realtime publisher returned invalid receipt evidence.');
                }
                $event->update([
                    'status' => 'published',
                    'attempt_count' => $event->attempt_count + 1,
                    'published_at' => now(),
                ]);
                AuditEvent::query()->create([
                    'tenant_id' => $this->tenantId,
                    'actor_id' => null,
                    'action' => 'lms.realtime.published',
                    'aggregate_type' => 'learning_realtime_event',
                    'aggregate_id' => $event->getKey(),
                    'after' => ['status' => 'published'],
                    'metadata' => [
                        'provider_receipt_hash' => $receipt['provider_receipt_hash'],
                        'payload_checksum' => $event->payload_checksum,
                    ],
                    'occurred_at' => now(),
                ]);
            }, attempts: 3);
        } catch (Throwable $error) {
            LearningRealtimeEvent::query()->whereKey($this->eventId)->update([
                'status' => $this->attempts() < $this->tries ? 'retrying' : 'failed',
                'attempt_count' => DB::raw('attempt_count + 1'),
            ]);
            throw $error;
        } finally {
            $databaseScope->clear();
            $context->clear();
        }
    }
}
