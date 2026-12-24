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
        $key = trim((string) $input['idempotency_key']);
        if (mb_strlen($key) < 16 || mb_strlen($key) > 160) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Idempotency keys must contain between 16 and 160 characters.',
            ]);
        }

        return DB::transaction(function () use ($actor, $assignment, $context, $input, $key): array {
            $tenantId = $context->tenantId();
            $studentId = (string) $input['student_id'];
            $attemptNumber = (int) $input['attempt_number'];
            $keyHash = hash('sha256', $key);

            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                ["lms-submission-key:{$tenantId}:{$keyHash}"],
            );
            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                ["lms-submission-attempt:{$tenantId}:{$assignment->getKey()}:{$studentId}:{$attemptNumber}"],
            );

            $lockedAssignment = LmsAssignment::query()
                ->lockForUpdate()
                ->findOrFail($assignment->getKey());

            $requestChecksum = $this->requestChecksum([
                'tenant_id' => $tenantId,
                'assignment_id' => (string) $lockedAssignment->getKey(),
                'actor_id' => (string) $actor->getKey(),
                'input' => $input,
            ]);

            $existing = LmsSubmission::query()
                ->where('idempotency_key', $key)
                ->lockForUpdate()
                ->first();
            if ($existing !== null) {
                $receipt = AuditEvent::query()
                    ->where('tenant_id', $tenantId)
                    ->where('action', 'lms.assignment.submitted')
                    ->where('aggregate_type', 'lms_submission')
                    ->where('aggregate_id', $existing->getKey())
                    ->where('actor_id', $actor->getKey())
                    ->orderByDesc('occurred_at')
                    ->first();
                $metadata = $receipt?->getAttribute('metadata');
                $recordedChecksum = is_array($metadata)
                    ? ($metadata['request_checksum'] ?? null)
                    : null;

                if (is_string($recordedChecksum) && hash_equals($recordedChecksum, $requestChecksum)) {
                    return ['submission' => $existing, 'replayed' => true];
                }

                throw ValidationException::withMessages([
                    'idempotency_key' => 'Submission replay does not match the original assignment, learner, attempt, actor or evidence.',
                ]);
            }

            $attemptCollision = LmsSubmission::query()
                ->where('lms_assignment_id', $lockedAssignment->getKey())
                ->where('student_id', $studentId)
                ->where('attempt_number', $attemptNumber)
                ->lockForUpdate()
                ->first();
            if ($attemptCollision !== null) {
                throw ValidationException::withMessages([
                    'attempt_number' => 'This assignment attempt already exists under a different idempotency key.',
                ]);
            }

            if ($lockedAssignment->status !== 'published') {
                throw ValidationException::withMessages(['assignment' => 'Only a published assignment accepts submissions.']);
            }

            $enrollment = LmsEnrollment::query()
                ->where('lms_course_id', $lockedAssignment->lms_course_id)
                ->where('student_id', $studentId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();
            if ($enrollment === null) {
                throw ValidationException::withMessages(['student_id' => 'An active course enrollment is required.']);
            }

            if ($attemptNumber > (int) $lockedAssignment->attempt_limit) {
                throw ValidationException::withMessages(['attempt_number' => 'Assignment attempt limit exceeded.']);
            }

            $submission = LmsSubmission::query()->create([
                'lms_assignment_id' => $lockedAssignment->getKey(),
                'student_id' => $studentId,
                'attempt_number' => $attemptNumber,
                'idempotency_key' => $key,
                'status' => 'submitted',
                'artifact_reference' => $input['artifact_reference'] ?? null,
                'artifact_checksum' => $input['artifact_checksum'] ?? null,
                'answer_checksum' => $input['answer_checksum'] ?? null,
                'submitted_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'lms.assignment.submitted',
                'aggregate_type' => 'lms_submission',
                'aggregate_id' => $submission->getKey(),
                'after' => [
                    'assignment_id' => $lockedAssignment->getKey(),
                    'attempt_number' => $submission->attempt_number,
                    'status' => 'submitted',
                ],
                'metadata' => [
                    'idempotency_key_hash' => $keyHash,
                    'artifact_checksum' => $submission->artifact_checksum,
                    'request_checksum' => $requestChecksum,
                ],
                'occurred_at' => now(),
            ]);

            return ['submission' => $submission, 'replayed' => false];
        }, attempts: 3);
    }

    /** @param array<string, mixed> $payload */
    private function requestChecksum(array $payload): string
    {
        return hash('sha256', json_encode($this->canonicalize($payload), JSON_THROW_ON_ERROR));
    }

    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->canonicalize($item), $value);
        }

        ksort($value, SORT_STRING);
        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalize($item);
        }

        return $value;
    }
}
