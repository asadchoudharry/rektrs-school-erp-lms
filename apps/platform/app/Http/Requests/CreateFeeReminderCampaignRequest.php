<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CreateFeeReminderCampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('finance.reminders.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'channel' => ['required', Rule::in(['email', 'sms', 'whatsapp', 'push'])],
            'template_key' => ['required', 'string', 'max:120'],
            'consent_basis' => ['required', Rule::in(['contract', 'legitimate_interest', 'explicit_consent'])],
            'audience_filters' => ['sometimes', 'array'],
            'timezone' => ['required', 'timezone:all'],
            'quiet_hours_start' => ['nullable', 'date_format:H:i'],
            'quiet_hours_end' => ['nullable', 'date_format:H:i'],
            'scheduled_for' => ['required', 'date', 'after:now'],
        ];
    }
}
