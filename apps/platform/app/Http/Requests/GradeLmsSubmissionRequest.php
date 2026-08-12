<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class GradeLmsSubmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('lms.gradebook.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'score_basis_points' => ['required', 'integer', 'between:0,10000'],
            'grading_version' => ['required', 'integer', 'min:1'],
            'publish' => ['sometimes', 'boolean'],
        ];
    }
}
