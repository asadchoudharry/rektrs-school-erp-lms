<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RegisterMobilePushSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('mobile.push.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'subscription_key' => ['required', 'string', 'min:16', 'max:180'],
            'provider' => ['required', Rule::in(['fcm', 'apns'])],
            'token_reference_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'token_secret_reference' => ['required', 'string', 'min:12', 'max:180'],
            'consent_basis' => ['required', Rule::in(['user_opt_in', 'guardian_opt_in', 'institution_notice'])],
            'locale' => ['required', Rule::in(['en', 'ur', 'ar'])],
            'quiet_hours_start' => ['nullable', 'date_format:H:i'],
            'quiet_hours_end' => ['nullable', 'date_format:H:i'],
        ];
    }
}
