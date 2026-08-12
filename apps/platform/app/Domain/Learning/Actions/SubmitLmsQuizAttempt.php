<?php

namespace App\Domain\Learning\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Learning\Models\LmsEnrollment;
use App\Domain\Learning\Models\LmsQuiz;
use App\Domain\Learning\Models\LmsQuizAttempt;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class SubmitLmsQuizAttempt
{
    /**
     * @param  array<string, mixed>  $input
     * @return array{attempt:LmsQuizAttempt,replayed:bool}
     */
    public function handle(User $actor, LmsQuiz $quiz, array $input): array
    {
        Gate::forUser($actor)->authorize('lms.quiz_attempts.create');
        $context = app(TenantContext::class);
        if ($quiz->status !== 'published') {
            throw ValidationException::withMessages(['quiz' => 'Only a published quiz accepts attempts.']);
        }
        if ((int) $input['attempt_number'] > (int) $quiz->attempt_limit) {
            throw ValidationException::withMessages(['attempt_number' => 'Quiz attempt limit exceeded.']);
        }
        if (! LmsEnrollment::query()
            ->where('lms_course_id', $quiz->lms_course_id)
            ->where('student_id', $input['student_id'])
            ->where('status', 'active')
            ->exists()) {
            throw ValidationException::withMessages(['student_id' => 'An active course enrollment is required.']);
        }

        return DB::transaction(function () use ($actor, $context, $input, $quiz): array {
            $key = trim((string) $input['idempotency_key']);
            $existing = LmsQuizAttempt::query()->where('idempotency_key', $key)->lockForUpdate()->first();
            if ($existing) {
                return ['attempt' => $existing, 'replayed' => true];
            }

            $attempt = LmsQuizAttempt::query()->create([
                'lms_quiz_id' => $quiz->getKey(),
                'student_id' => $input['student_id'],
                'attempt_number' => $input['attempt_number'],
                'idempotency_key' => $key,
                'status' => 'submitted',
                'response_checksum' => $input['response_checksum'],
                'score_basis_points' => $input['score_basis_points'],
                'started_at' => $input['started_at'],
                'submitted_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'lms.quiz_attempt.submitted',
                'aggregate_type' => 'lms_quiz_attempt',
                'aggregate_id' => $attempt->getKey(),
                'after' => [
                    'quiz_id' => $quiz->getKey(),
                    'attempt_number' => $attempt->attempt_number,
                    'score_basis_points' => $attempt->score_basis_points,
                ],
                'metadata' => ['response_checksum' => $attempt->response_checksum],
                'occurred_at' => now(),
            ]);

            return ['attempt' => $attempt, 'replayed' => false];
        }, attempts: 3);
    }
}
