<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RegisterEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('operations.employees.create') ?? false;
    }

    public function rules(): array
    {
        return [
            'user_id' => ['nullable', 'uuid'],
            'employee_number' => ['required', 'string', 'max:80'],
            'display_name' => ['required', 'string', 'max:180'],
            'department_code' => ['required', 'string', 'max:80'],
            'designation_code' => ['required', 'string', 'max:80'],
            'employment_type' => ['required', Rule::in(['permanent', 'contract', 'part_time', 'volunteer'])],
            'joined_on' => ['required', 'date'],
            'contact_reference_hash' => ['nullable', 'regex:/^[a-f0-9]{64}$/'],
            'document_bundle_checksum' => ['nullable', 'regex:/^[a-f0-9]{64}$/'],
            'metadata' => ['sometimes', 'array'],
            'event_key' => ['required', 'string', 'min:16', 'max:180'],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ];
    }
}
