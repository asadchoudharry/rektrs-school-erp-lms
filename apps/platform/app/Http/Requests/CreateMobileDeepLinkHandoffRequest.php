<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CreateMobileDeepLinkHandoffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('mobile.deep-links.create') ?? false;
    }

    public function rules(): array
    {
        return [
            'handoff_key' => ['required', 'string', 'min:16', 'max:180'],
            'route_name' => ['required', Rule::in(['payment.intent', 'live.session', 'document.view'])],
            'subject_reference_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'request_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'expires_at' => ['required', 'date', 'after:now'],
        ];
    }
}
