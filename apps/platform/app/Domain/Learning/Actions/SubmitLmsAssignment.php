<?php

namespace App\Domain\Learning\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Learning\Models\LmsAssignment;
use App\Domain\Learning\Models\LmsEnrollment;
use App\Domain\Learning\Models\LmsSubmission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class SubmitLmsAssignment
{
    /**
     * @param  array<string, mixed>  $input
     * @return array{submission:LmsSubmission,replayed:bool}
     */
    public function handle(User $actor, LmsAssignment $assignment, array $input): array
    {
        Gate::forUser($actor)->authorize('lms.submissions.create');
        $context = app(TenantContext::class);
        if ($assignment->status !== 'published') {
            throw ValidationException::withMessages(['assignment' => 'Only a published assignment accepts submissions.']);
        }
        $enrolled = LmsEnrollment::query()
            ->where('lms_course_id', $assignment->lms_course_id)
            ->where('student_id', $input['student_id'])
            ->where('status', 'active')
            ->exists();
        if (! $enrolled) {
            throw ValidationException::withMessages(['student_id' => 'An active course enrollment is required.']);
        }
        if ((int) $input['attempt_number'] > (int) $assignment->attempt_limit) {
            throw ValidationException::withMessages(['attempt_number' => 'Assignment attempt limit exceeded.']);
        }

        return DB::transaction(function () use ($actor, $assignment, $context, $input): array {
            $key = trim((string) $input['idempotency_key']);
            $existing = LmsSubmission::query()
                ->where('idempotency_key', $key)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                return ['submission' => $existing, 'replayed' => true];
            }

            $submission = LmsSubmission::query()->create([
                'lms_assignment_id' => $assignment->getKey(),
                'student_id' => $input['student_id'],
                'attempt_number' => $input['attempt_number'],
                'idempotency_key' => $key,
                'status' => 'submitted',
                'artifact_reference' => $input['artifact_reference'] ?? null,
                'artifact_checksum' => $input['artifact_checksum'] ?? null,
                'answer_checksum' => $input['answer_checksum'] ?? null,
                'submitted_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'lms.assignment.submitted',
                'aggregate_type' => 'lms_submission',
                'aggregate_id' => $submission->getKey(),
                'after' => [
                    'assignment_id' => $assignment->getKey(),
                    'attempt_number' => $submission->attempt_number,
                    'status' => 'submitted',
                ],
                'metadata' => [
                    'idempotency_key_hash' => hash('sha256', $key),
                    'artifact_checksum' => $submission->artifact_checksum,
                ],
                'occurred_at' => now(),
            ]);

            return ['submission' => $submission, 'replayed' => false];
        }, attempts: 3);
    }
}
