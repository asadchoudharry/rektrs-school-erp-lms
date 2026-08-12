<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ActivateInstitutionPackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('extensions.pack_activations.approve') ?? false;
    }

    public function rules(): array
    {
        return [
            'activation_key' => ['required', 'string', 'min:16', 'max:180'],
            'jurisdiction_code' => ['required', Rule::in(['PK', 'SA', 'AE', 'GB', 'US', 'EU', 'IN'])],
            'institution_type' => ['required', Rule::in([
                'school',
                'college',
                'university',
                'training_centre',
                'quran_centre',
                'medical_college',
                'aviation_academy',
                'corporate_academy',
            ])],
            'localization_bundle_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'policy_bundle_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'configuration_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'requested_by' => ['required', 'uuid'],
        ];
    }
}
