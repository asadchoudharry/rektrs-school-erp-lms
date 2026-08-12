<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RecordLtiLaunchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('lms.lti.launch') ?? false;
    }

    public function rules(): array
    {
        return [
            'launch_key' => ['required', 'string', 'min:16', 'max:180'],
            'student_id' => ['nullable', 'uuid'],
            'nonce_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'state_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'subject_reference_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'message_type' => ['required', Rule::in([
                'LtiResourceLinkRequest',
                'LtiDeepLinkingRequest',
            ])],
            'target_link_uri_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'jwt_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ];
    }
}
