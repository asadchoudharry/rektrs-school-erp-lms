<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ReviewLearnerRiskSignalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('intelligence.risk_signals.review') ?? false;
    }

    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(['monitor', 'dismissed'])],
            'reason_code' => ['required', 'string', 'min:3', 'max:80'],
        ];
    }
}
