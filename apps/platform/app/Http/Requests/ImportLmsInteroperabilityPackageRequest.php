<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ImportLmsInteroperabilityPackageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('lms.interoperability.import') ?? false;
    }

    public function rules(): array
    {
        return [
            'profile' => ['required', Rule::in(['scorm_1_2', 'scorm_2004_4th'])],
            'package_key' => ['required', 'string', 'min:16', 'max:180'],
            'storage_disk' => ['required', 'string', 'max:48'],
            'storage_path' => ['required', 'string', 'max:500'],
            'content_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'manifest_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'mime_type' => ['required', Rule::in(['application/zip', 'application/x-zip-compressed'])],
            'size_bytes' => ['required', 'integer', 'min:1', 'max:536870912'],
            'launch_metadata' => ['sometimes', 'array'],
        ];
    }
}
