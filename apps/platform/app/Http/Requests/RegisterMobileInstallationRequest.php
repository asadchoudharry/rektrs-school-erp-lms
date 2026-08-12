<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RegisterMobileInstallationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('mobile.devices.register') ?? false;
    }

    public function rules(): array
    {
        return [
            'installation_key' => ['required', 'string', 'min:16', 'max:180'],
            'device_reference_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'device_public_key_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'platform' => ['required', Rule::in(['android', 'ios'])],
            'app_version' => ['required', 'string', 'max:32'],
            'os_version' => ['required', 'string', 'max:64'],
            'attestation_status' => ['required', Rule::in(['passed', 'pending', 'failed', 'unsupported'])],
            'attestation_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ];
    }
}
