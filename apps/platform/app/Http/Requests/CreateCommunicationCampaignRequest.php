<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CreateCommunicationCampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('communications.campaigns.create') ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'kind' => ['required', Rule::in(['announcement', 'course_update', 'absence', 'result', 'emergency'])],
            'template_key' => ['required', 'string', 'max:120'],
            'content_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'channels' => ['required', 'array', 'min:1', 'max:5'],
            'channels.*' => ['required', 'distinct', Rule::in(['in_app', 'email', 'sms', 'whatsapp', 'push'])],
            'audience_filters' => ['sometimes', 'array'],
            'consent_basis' => ['required', Rule::in(['contract', 'legitimate_interest', 'explicit_consent', 'vital_interest'])],
            'timezone' => ['required', 'timezone:all'],
            'quiet_hours_start' => ['nullable', 'date_format:H:i'],
            'quiet_hours_end' => ['nullable', 'date_format:H:i'],
            'scheduled_for' => ['required', 'date', 'after:now'],
        ];
    }
}
