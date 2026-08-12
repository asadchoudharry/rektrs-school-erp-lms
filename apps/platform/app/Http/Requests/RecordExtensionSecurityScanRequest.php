<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RecordExtensionSecurityScanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('extensions.security_scans.record') ?? false;
    }

    public function rules(): array
    {
        return [
            'scan_key' => ['required', 'string', 'min:16', 'max:180'],
            'signature_valid' => ['required', 'boolean'],
            'malware_status' => ['required', Rule::in(['clean', 'infected', 'scan_error'])],
            'sandbox_status' => ['required', Rule::in(['passed', 'failed'])],
            'network_policy' => ['required', Rule::in(['denied', 'allowlisted'])],
            'filesystem_policy' => ['required', Rule::in(['read_only', 'isolated_write', 'unrestricted'])],
            'scanner_version' => ['required', 'string', 'max:80'],
            'findings_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ];
    }
}
