<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RegisterExtensionPackageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('extensions.packages.submit') ?? false;
    }

    public function rules(): array
    {
        return [
            'package_key' => ['required', 'string', 'min:16', 'max:180'],
            'package_type' => ['required', Rule::in(['country_pack', 'specialist_pack', 'academic_adapter', 'reporting_adapter'])],
            'name' => ['required', 'string', 'min:3', 'max:180'],
            'version' => ['required', 'regex:/^\d+\.\d+\.\d+$/'],
            'manifest_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'signature_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'requested_permissions' => ['required', 'array', 'min:1', 'max:20'],
            'requested_permissions.*' => ['required', 'string', 'max:120'],
            'data_scopes' => ['required', 'array', 'max:20'],
            'data_scopes.*' => ['required', 'string', 'max:120'],
        ];
    }
}
