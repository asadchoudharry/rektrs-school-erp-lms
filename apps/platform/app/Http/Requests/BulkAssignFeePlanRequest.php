<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class BulkAssignFeePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('finance.fee_assignments.manage') ?? false;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'assignments' => ['required', 'array', 'min:1', 'max:100'],
            'assignments.*' => ['required', 'array'],
            'assignments.*.family_account_id' => ['required', 'uuid'],
            'assignments.*.student_id' => ['nullable', 'uuid'],
            'assignments.*.assignment_key' => ['required', 'string', 'min:16', 'max:160', 'distinct'],
            'assignments.*.assigned_on' => ['required', 'date'],
            'assignments.*.starts_on' => ['required', 'date'],
            'assignments.*.ends_on' => ['nullable', 'date', 'after_or_equal:assignments.*.starts_on'],
            'assignments.*.next_due_on' => ['nullable', 'date', 'after_or_equal:assignments.*.starts_on'],
            'assignments.*.policy_reference' => ['nullable', 'string', 'max:160'],
        ];
    }
}
