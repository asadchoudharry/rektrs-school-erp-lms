<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class AssignFeePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('finance.fee_assignments.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'family_account_id' => ['required', 'uuid'],
            'student_id' => ['nullable', 'uuid'],
            'assignment_key' => ['required', 'string', 'min:16', 'max:160'],
            'assigned_on' => ['required', 'date'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'next_due_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'policy_reference' => ['nullable', 'string', 'max:160'],
        ];
    }
}
