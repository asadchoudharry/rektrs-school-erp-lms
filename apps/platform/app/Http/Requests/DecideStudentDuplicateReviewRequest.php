<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class DecideStudentDuplicateReviewRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(['canonicalize', 'not_duplicate'])],
            'decision_reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
