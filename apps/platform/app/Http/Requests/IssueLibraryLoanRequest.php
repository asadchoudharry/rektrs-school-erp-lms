<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class IssueLibraryLoanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('operations.library.issue') ?? false;
    }

    public function rules(): array
    {
        return [
            'borrower_type' => ['required', Rule::in(['student', 'employee', 'external_member'])],
            'borrower_id' => ['required', 'uuid'],
            'loan_key' => ['required', 'string', 'min:16', 'max:180'],
            'issued_at' => ['required', 'date'],
            'due_at' => ['required', 'date', 'after:issued_at'],
            'condition_out_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ];
    }
}
