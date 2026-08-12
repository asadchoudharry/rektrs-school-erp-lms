<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ModerateLearningDiscussionPostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('lms.discussions.moderate') ?? false;
    }

    public function rules(): array
    {
        return [
            'event_key' => ['required', 'string', 'min:16', 'max:180'],
            'decision' => ['required', Rule::in(['visible', 'hidden', 'rejected'])],
            'reason_code' => ['required', 'string', 'max:64'],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ];
    }
}
