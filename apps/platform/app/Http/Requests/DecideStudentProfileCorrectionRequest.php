<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class DecideStudentProfileCorrectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('sis.students.profile.approve') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'decision_reason' => ['nullable', 'required_if:decision,rejected', 'string', 'max:500'],
        ];
    }
}
