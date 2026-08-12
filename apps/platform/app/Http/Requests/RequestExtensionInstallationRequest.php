<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class RequestExtensionInstallationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('extensions.installations.request') ?? false;
    }

    public function rules(): array
    {
        return [
            'installation_key' => ['required', 'string', 'min:16', 'max:180'],
            'configuration_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'granted_permissions' => ['required', 'array', 'min:1', 'max:20'],
            'granted_permissions.*' => ['required', 'string', 'max:120'],
        ];
    }
}
