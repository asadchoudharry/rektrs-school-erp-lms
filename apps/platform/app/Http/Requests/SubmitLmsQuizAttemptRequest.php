<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class SubmitLmsQuizAttemptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('lms.quiz_attempts.create') ?? false;
    }

    public function rules(): array
    {
        return [
            'student_id' => ['required', 'uuid'],
            'attempt_number' => ['required', 'integer', 'min:1', 'max:20'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:160'],
            'response_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'score_basis_points' => ['required', 'integer', 'between:0,10000'],
            'started_at' => ['required', 'date', 'before_or_equal:now'],
        ];
    }
}
