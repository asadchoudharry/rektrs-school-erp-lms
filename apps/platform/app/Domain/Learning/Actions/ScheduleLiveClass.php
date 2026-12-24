<?php

namespace App\Domain\Learning\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Learning\Models\LiveClassSession;
use App\Domain\Learning\Models\LiveProviderProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ScheduleLiveClass
{
    /**
     * @param  array<string, mixed>  $input
     * @return array{session:LiveClassSession,replayed:bool}
     */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('live_classes.sessions.manage');
        $context = app(TenantContext::class);
        $profile = LiveProviderProfile::query()->findOrFail($input['live_provider_profile_id']);
        if ($profile->status !== 'enabled') {
            throw ValidationException::withMessages(['provider' => 'The live-class provider profile is not enabled.']);
        }
        if ($profile->provider !== $input['provider']) {
            throw ValidationException::withMessages(['provider' => 'Provider profile and requested provider do not match.']);
        }
        if (strtotime((string) $input['ends_at']) <= strtotime((string) $input['starts_at'])) {
            throw ValidationException::withMessages(['ends_at' => 'Live class must end after it starts.']);
        }

        return DB::transaction(function () use ($actor, $context, $input, $profile): array {
            $key = trim((string) $input['external_event_key']);
            $existing = LiveClassSession::query()
                ->where('external_event_key', $key)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                return ['session' => $existing, 'replayed' => true];
            }

            $conflict = LiveClassSession::query()
                ->where('status', 'scheduled')
                ->where(function ($query) use ($input): void {
                    $query->when(
                        $input['lms_course_id'] ?? null,
                        fn ($nested) => $nested->where('lms_course_id', $input['lms_course_id']),
                    )->when(
                        $input['academic_section_id'] ?? null,
                        fn ($nested) => $nested->orWhere('academic_section_id', $input['academic_section_id']),
                    );
                })
                ->where('starts_at', '<', $input['ends_at'])
                ->where('ends_at', '>', $input['starts_at'])
                ->exists();
            if ($conflict) {
                throw ValidationException::withMessages(['schedule' => 'The audience already has an overlapping live class.']);
            }

            $session = LiveClassSession::query()->create([
                'institution_id' => $context->institutionId(),
                'campus_id' => $context->campusId(),
                'academic_session_id' => $context->academicSessionId(),
                'lms_course_id' => $input['lms_course_id'] ?? null,
                'academic_section_id' => $input['academic_section_id'] ?? null,
                'live_provider_profile_id' => $profile->getKey(),
                'external_event_key' => $key,
                'provider' => $input['provider'],
                'title' => $input['title'],
                'timezone' => $input['timezone'],
                'starts_at' => $input['starts_at'],
                'ends_at' => $input['ends_at'],
                'join_policy' => $input['join_policy'],
                'recording_policy' => $input['recording_policy'],
                'status' => 'scheduled',
                'created_by' => $actor->getKey(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'live_class.session.scheduled',
                'aggregate_type' => 'live_class_session',
                'aggregate_id' => $session->getKey(),
                'after' => [
                    'provider' => $session->provider,
                    'starts_at' => $session->starts_at?->toIso8601String(),
                    'ends_at' => $session->ends_at?->toIso8601String(),
                    'join_policy' => $session->join_policy,
                    'recording_policy' => $session->recording_policy,
                ],
                'metadata' => ['external_event_key_hash' => hash('sha256', $key)],
                'occurred_at' => now(),
            ]);

            return ['session' => $session, 'replayed' => false];
        }, attempts: 3);
    }
}
