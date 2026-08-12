<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class TransitionEmploymentLifecycleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('operations.employees.transition') ?? false;
    }

    public function rules(): array
    {
        return [
            'event_key' => ['required', 'string', 'min:16', 'max:180'],
            'to_status' => ['required', Rule::in(['active', 'leave', 'suspended', 'offboarded'])],
            'reason_code' => ['required', 'string', 'max:80'],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'occurred_at' => ['required', 'date'],
        ];
    }
}
