<?php

namespace App\Domain\Learning\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Learning\Models\LiveClassAttendanceEvent;
use App\Domain\Learning\Models\LiveClassSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RecordLiveAttendanceEvent
{
    /**
     * @param  array<string, mixed>  $input
     * @return array{event:LiveClassAttendanceEvent,replayed:bool}
     */
    public function handle(User $actor, LiveClassSession $session, array $input): array
    {
        Gate::forUser($actor)->authorize('live_classes.attendance.ingest');
        $context = app(TenantContext::class);

        return DB::transaction(function () use ($actor, $context, $input, $session): array {
            $key = trim((string) $input['event_key']);
            $existing = LiveClassAttendanceEvent::query()
                ->where('event_key', $key)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if (
                    (string) $existing->live_class_session_id !== (string) $session->getKey()
                    || ! hash_equals((string) $existing->payload_checksum, (string) $input['payload_checksum'])
                ) {
                    throw ValidationException::withMessages([
                        'event_key' => 'Provider event identity was replayed with different session or payload evidence.',
                    ]);
                }

                return ['event' => $existing, 'replayed' => true];
            }

            $event = LiveClassAttendanceEvent::query()->create([
                'live_class_session_id' => $session->getKey(),
                'student_id' => $input['student_id'] ?? null,
                'event_key' => $key,
                'participant_reference_hash' => $input['participant_reference_hash'],
                'event_type' => $input['event_type'],
                'source' => $input['source'],
                'payload_checksum' => $input['payload_checksum'],
                'occurred_at' => $input['occurred_at'],
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'live_class.attendance_event.recorded',
                'aggregate_type' => 'live_class_attendance_event',
                'aggregate_id' => $event->getKey(),
                'after' => [
                    'session_id' => $session->getKey(),
                    'event_type' => $event->event_type,
                    'source' => $event->source,
                    'occurred_at' => $event->occurred_at?->toIso8601String(),
                ],
                'metadata' => [
                    'event_key_hash' => hash('sha256', $key),
                    'payload_checksum' => $event->payload_checksum,
                ],
                'occurred_at' => now(),
            ]);

            return ['event' => $event, 'replayed' => false];
        }, attempts: 3);
    }
}
