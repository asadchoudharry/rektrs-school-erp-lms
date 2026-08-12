<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class TransitionAdmissionApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('admissions.applications.decide') ?? false;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in([
                'under_review',
                'interview',
                'waitlisted',
                'offered',
                'rejected',
                'accepted',
                'expired',
                'withdrawn',
            ])],
            'score_basis_points' => ['nullable', 'integer', 'between:0,10000'],
            'reason' => ['nullable', 'string', 'max:250'],
            'evidence' => ['nullable', 'array'],
        ];
    }
}
