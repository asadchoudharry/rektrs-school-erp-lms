<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RegisterFrontOfficeVisitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('operations.front_office.visits.register') ?? false;
    }

    public function rules(): array
    {
        return [
            'visit_key' => ['required', 'string', 'min:16', 'max:180'],
            'visitor_reference_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'contact_reference_hash' => ['nullable', 'regex:/^[a-f0-9]{64}$/'],
            'purpose_code' => ['required', 'string', 'max:80'],
            'host_user_id' => ['nullable', 'uuid'],
            'gate_pass_number' => ['required', 'string', 'max:80'],
            'allowed_areas' => ['required', 'array', 'min:1', 'max:20'],
            'allowed_areas.*' => ['string', 'max:120'],
            'consent_basis' => ['required', Rule::in(['legitimate_interest', 'explicit_consent', 'vital_interest'])],
            'expected_at' => ['required', 'date'],
            'retention_expires_at' => ['required', 'date', 'after:expected_at'],
        ];
    }
}
