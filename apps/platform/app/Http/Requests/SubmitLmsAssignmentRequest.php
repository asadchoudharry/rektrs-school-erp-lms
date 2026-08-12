<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class SubmitLmsAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('lms.submissions.create') ?? false;
    }

    public function rules(): array
    {
        return [
            'student_id' => ['required', 'uuid'],
            'attempt_number' => ['required', 'integer', 'min:1', 'max:20'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:160'],
            'artifact_reference' => ['nullable', 'string', 'max:500'],
            'artifact_checksum' => ['nullable', 'regex:/^[a-f0-9]{64}$/'],
            'answer_checksum' => ['nullable', 'regex:/^[a-f0-9]{64}$/'],
        ];
    }
}
