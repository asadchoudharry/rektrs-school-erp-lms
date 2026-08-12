<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class IssueLearningCertificateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('lms.certificates.issue') ?? false;
    }

    public function rules(): array
    {
        return [
            'student_id' => ['required', 'uuid'],
            'issuance_key' => ['required', 'string', 'min:16', 'max:180'],
            'verification_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ];
    }
}
