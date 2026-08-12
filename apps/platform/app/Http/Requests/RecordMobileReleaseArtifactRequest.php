<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RecordMobileReleaseArtifactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('mobile.releases.prepare') ?? false;
    }

    public function rules(): array
    {
        return [
            'artifact_key' => ['required', 'string', 'min:16', 'max:180'],
            'platform' => ['required', Rule::in(['android', 'ios'])],
            'build_version' => ['required', 'string', 'max:48'],
            'source_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'signing_identity_hash' => ['nullable', 'regex:/^[a-f0-9]{64}$/'],
            'privacy_manifest_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'sbom_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'accessibility_report_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ];
    }
}
