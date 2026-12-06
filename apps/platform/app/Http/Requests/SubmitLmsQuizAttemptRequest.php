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
            'response_checksum' => ['required_without:answers', 'prohibited_with:answers', 'regex:/^[a-f0-9]{64}$/'],
            'score_basis_points' => ['required_without:answers', 'prohibited_with:answers', 'integer', 'between:0,10000'],
            'answers' => ['sometimes', 'required', 'array', 'list', 'min:1', 'max:100'],
            'answers.*' => ['required', 'array:item_id,selected_index'],
            'answers.*.item_id' => ['required', 'uuid', 'distinct'],
            'answers.*.selected_index' => ['required', 'integer:strict', 'min:0'],
            'started_at' => ['required', 'date', 'before_or_equal:now'],
        ];
    }
}
