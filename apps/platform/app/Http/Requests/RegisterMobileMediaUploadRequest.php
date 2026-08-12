<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RegisterMobileMediaUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('mobile.media.create') ?? false;
    }

    public function rules(): array
    {
        return [
            'upload_key' => ['required', 'string', 'min:16', 'max:180'],
            'owner_reference_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'purpose' => ['required', Rule::in(['assignment', 'profile_document', 'medical_note', 'service_desk'])],
            'mime_type' => ['required', Rule::in(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])],
            'byte_size' => ['required', 'integer', 'between:1,26214400'],
            'content_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'storage_reference' => ['required', 'string', 'max:240', 'regex:/^(r2|s3):\/\/[a-z0-9._\/-]+$/'],
            'expires_at' => ['required', 'date', 'after:now'],
        ];
    }
}
