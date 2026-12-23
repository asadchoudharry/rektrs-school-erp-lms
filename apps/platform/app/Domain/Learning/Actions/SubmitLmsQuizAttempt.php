<?php

namespace App\Domain\Learning\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Learning\Models\LmsCourse;
use App\Domain\Learning\Models\LmsEnrollment;
use App\Domain\Learning\Models\LmsQuiz;
use App\Domain\Learning\Models\LmsQuizAttempt;
use App\Domain\Learning\Models\QuestionBankAssembly;
use App\Domain\Learning\Models\QuestionBankItemResult;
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
            $tenant = $context->tenantId();
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["lms-quiz-attempt:{$tenant}:{$key}"]);
            $lockedQuiz = LmsQuiz::query()->whereKey($quiz->getKey())->lockForUpdate()->firstOrFail();
            if ($lockedQuiz->status !== 'published' || (int) $input['attempt_number'] > (int) $lockedQuiz->attempt_limit) {
                throw ValidationException::withMessages(['quiz' => 'Quiz is not available for this attempt.']);
            }
            $assembly = QuestionBankAssembly::query()->where('quiz_id', $lockedQuiz->getKey())->first();
            if ($assembly !== null && (array_key_exists('score_basis_points', $input) || array_key_exists('response_checksum', $input))) {
                throw ValidationException::withMessages(['answers' => 'Assembled quizzes accept answers only.']);
            }
            $evidence = [];
            $institution = null;
            if ($assembly !== null) {
                $institution = (string) $assembly->getAttribute('institution_id');
                $course = LmsCourse::query()->whereKey($lockedQuiz->lms_course_id)->where('institution_id', $institution)->firstOrFail();
                if ($context->institutionId() !== $institution
                    || ($course->getAttribute('campus_id') !== null && $context->campusId() !== $course->getAttribute('campus_id'))
                    || ! hash_equals((string) $lockedQuiz->question_bank_checksum, (string) $assembly->getAttribute('content_checksum'))) {
                    throw ValidationException::withMessages(['quiz' => 'Quiz assembly is outside the active context or has changed.']);
                }
                $scored = app(ScoreQuestionBankAssembly::class)->handle($assembly, $input['answers'] ?? null);
                $evidence = $scored['items'];
                $input['score_basis_points'] = $scored['score_basis_points'];
                $input['response_checksum'] = $scored['response_checksum'];
            } elseif (array_key_exists('answers', $input) || ! isset($input['score_basis_points'], $input['response_checksum'])) {
                throw ValidationException::withMessages(['answers' => 'An assembled quiz is required for answer-based scoring.']);
            }

            $existing = LmsQuizAttempt::query()->where('idempotency_key', $key)->lockForUpdate()->first();
            if ($existing !== null) {
                if ((string) $existing->lms_quiz_id !== (string) $quiz->getKey()
                    || (string) $existing->student_id !== (string) $input['student_id']
                    || (int) $existing->attempt_number !== (int) $input['attempt_number']
                    || ! hash_equals((string) $existing->response_checksum, (string) $input['response_checksum'])
                    || (int) $existing->score_basis_points !== (int) $input['score_basis_points']) {
                    throw ValidationException::withMessages(['idempotency_key' => 'Attempt replay does not match the original submission.']);
                }

                return ['attempt' => $existing, 'replayed' => true];
            }
            if (LmsQuizAttempt::query()->where('lms_quiz_id', $quiz->getKey())
                ->where('student_id', $input['student_id'])->where('attempt_number', $input['attempt_number'])->exists()) {
                throw ValidationException::withMessages(['attempt_number' => 'This attempt already exists.']);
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

            if ($assembly !== null) {
                foreach ($evidence as $itemId => $correct) {
                    $receipt = hash('sha256', (string) $attempt->getKey().':'.$itemId);
                    QuestionBankItemResult::query()->create([
                        'institution_id' => $institution,
                        'assembly_id' => $assembly->getKey(),
                        'quiz_id' => $quiz->getKey(),
                        'attempt_id' => $attempt->getKey(),
                        'item_id' => $itemId,
                        'correct' => $correct,
                        'source' => 'server_scored',
                        'selected_index' => $scored['selections'][$itemId],
                        'request_key' => $receipt,
                        'request_checksum' => (string) $attempt->response_checksum,
                    ]);
                }
            }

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
