<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class IssueVerifiableCredentialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('credentials.issue') ?? false;
    }

    public function rules(): array
    {
        return [
            'credential_key' => ['required', 'string', 'min:16', 'max:180'],
            'credential_type' => ['required', Rule::in(['certificate', 'transcript', 'badge', 'micro_credential'])],
            'subject_reference_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'achievement_reference_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'schema_version' => ['required', 'string', 'max:48'],
            'issuer_reference' => ['required', 'string', 'min:8', 'max:180'],
            'proof_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'requested_by' => ['required', 'uuid'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ];
    }
}
