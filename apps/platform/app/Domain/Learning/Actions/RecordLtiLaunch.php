<?php

namespace App\Domain\Learning\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Learning\Models\LmsCourse;
use App\Domain\Learning\Models\LmsLtiLaunch;
use App\Domain\Learning\Models\LmsLtiToolRegistration;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RecordLtiLaunch
{
    /** @param array<string, mixed> $input
     *  @return array{launch: LmsLtiLaunch, replayed: bool}
     */
    public function handle(
        User $actor,
        LmsLtiToolRegistration $registration,
        LmsCourse $course,
        array $input,
    ): array {
        Gate::forUser($actor)->authorize('lms.lti.launch');
        $context = app(TenantContext::class);
        if ($registration->status !== 'enabled' || $registration->verified_at === null) {
            throw ValidationException::withMessages(['tool' => 'LTI registration is not enabled and verified.']);
        }
        if ($course->status !== 'published') {
            throw ValidationException::withMessages(['course' => 'LTI launches require a published course.']);
        }
        if (
            (string) $registration->institution_id !== (string) $course->institution_id
            || (string) $registration->institution_id !== (string) $context->institutionId()
        ) {
            throw ValidationException::withMessages(['tool' => 'LTI tool and course institutions do not match.']);
        }

        return DB::transaction(function () use ($actor, $context, $course, $input, $registration): array {
            $existing = LmsLtiLaunch::query()
                ->where('launch_key', $input['launch_key'])
                ->lockForUpdate()
                ->first();
            if ($existing !== null) {
                if (
                    (string) $existing->lms_course_id !== (string) $course->getKey()
                    || ! hash_equals((string) $existing->nonce_hash, (string) $input['nonce_hash'])
                    || ! hash_equals((string) $existing->state_hash, (string) $input['state_hash'])
                    || ! hash_equals((string) $existing->jwt_evidence_checksum, (string) $input['jwt_evidence_checksum'])
                ) {
                    throw ValidationException::withMessages([
                        'launch_key' => 'LTI launch identity was replayed with different evidence.',
                    ]);
                }

                return ['launch' => $existing, 'replayed' => true];
            }
            if (LmsLtiLaunch::query()->where('nonce_hash', $input['nonce_hash'])->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['nonce_hash' => 'LTI nonce replay rejected.']);
            }

            $launch = LmsLtiLaunch::query()->create([
                'lms_lti_tool_registration_id' => $registration->getKey(),
                'lms_course_id' => $course->getKey(),
                'student_id' => $input['student_id'] ?? null,
                'launch_key' => $input['launch_key'],
                'nonce_hash' => $input['nonce_hash'],
                'state_hash' => $input['state_hash'],
                'subject_reference_hash' => $input['subject_reference_hash'],
                'message_type' => $input['message_type'],
                'target_link_uri_hash' => $input['target_link_uri_hash'],
                'jwt_evidence_checksum' => $input['jwt_evidence_checksum'],
                'status' => 'accepted',
                'launched_at' => now(),
                'expires_at' => now()->addMinutes(5),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'lms.lti.launch.accepted',
                'aggregate_type' => 'lms_lti_launch',
                'aggregate_id' => $launch->getKey(),
                'after' => [
                    'message_type' => $launch->message_type,
                    'status' => $launch->status,
                    'expires_at' => $launch->expires_at?->toIso8601String(),
                ],
                'metadata' => [
                    'nonce_policy' => 'single_use_hash',
                    'state_policy' => 'single_use_hash',
                    'subject_boundary' => 'pseudonymous_hash',
                    'jwt_evidence_checksum' => $launch->jwt_evidence_checksum,
                ],
                'occurred_at' => now(),
            ]);

            return ['launch' => $launch, 'replayed' => false];
        }, attempts: 3);
    }
}
