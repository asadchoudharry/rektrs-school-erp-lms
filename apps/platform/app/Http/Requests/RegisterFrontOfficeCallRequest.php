<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RegisterFrontOfficeCallRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('operations.front_office.calls.register') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'call_key' => ['required', 'string', 'min:16', 'max:180'],
            'direction' => ['required', Rule::in(['incoming', 'outgoing'])],
            'contact_name' => ['required', 'string', 'max:160'],
            'phone_number' => ['required', 'string', 'regex:/^\+?[0-9][0-9 ()-]{5,29}$/'],
            'called_at' => ['required', 'date', 'before_or_equal:now'],
            'duration_seconds' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
