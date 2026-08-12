<?php

namespace App\Domain\Learning\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Learning\Models\LearningRealtimeEvent;
use App\Jobs\Learning\PublishLearningRealtimeEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class QueueLearningRealtimeEvent
{
    /** @param array<string, mixed> $input
     *  @return array{event: LearningRealtimeEvent, replayed: bool}
     */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('lms.realtime.publish');
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);

        return DB::transaction(function () use ($actor, $context, $input, $institutionId): array {
            $existing = LearningRealtimeEvent::query()
                ->where('event_key', $input['event_key'])
                ->lockForUpdate()
                ->first();
            if ($existing !== null) {
                if (! hash_equals((string) $existing->payload_checksum, (string) $input['payload_checksum'])) {
                    throw ValidationException::withMessages([
                        'event_key' => 'Realtime event identity was replayed with different payload evidence.',
                    ]);
                }

                return ['event' => $existing, 'replayed' => true];
            }
            $event = LearningRealtimeEvent::query()->create([
                'institution_id' => $institutionId,
                'event_key' => $input['event_key'],
                'channel_hash' => $input['channel_hash'],
                'event_type' => $input['event_type'],
                'payload_checksum' => $input['payload_checksum'],
                'audience_policy' => $input['audience_policy'],
                'status' => 'queued',
                'expires_at' => now()->addMinutes(10),
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'lms.realtime.queued',
                'aggregate_type' => 'learning_realtime_event',
                'aggregate_id' => $event->getKey(),
                'after' => [
                    'event_type' => $event->event_type,
                    'status' => 'queued',
                    'expires_at' => $event->expires_at?->toIso8601String(),
                ],
                'metadata' => [
                    'payload_checksum' => $event->payload_checksum,
                    'audience_policy' => $event->audience_policy,
                ],
                'occurred_at' => now(),
            ]);
            PublishLearningRealtimeEvent::dispatch(
                $context->tenantId(),
                $institutionId,
                $context->campusId(),
                $event->getKey(),
            )->afterCommit();

            return ['event' => $event, 'replayed' => false];
        }, attempts: 3);
    }
}
