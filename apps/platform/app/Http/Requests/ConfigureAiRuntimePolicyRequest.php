<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ConfigureAiRuntimePolicyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('intelligence.runtime_policies.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'policy_key' => ['required', 'string', 'min:16', 'max:180'],
            'request_limit' => ['required', 'integer', 'between:1,100000'],
            'token_limit' => ['required', 'integer', 'between:1000,1000000000'],
            'cost_limit_microunits' => ['required', 'integer', 'between:1,1000000000000'],
            'max_context_records' => ['required', 'integer', 'between:1,100'],
            'failure_threshold' => ['required', 'integer', 'between:1,20'],
            'cooldown_seconds' => ['required', 'integer', 'between:30,86400'],
            'window_starts_at' => ['required', 'date'],
            'window_ends_at' => ['required', 'date', 'after:window_starts_at'],
        ];
    }
}
