<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CreateLearnerRiskSignalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('intelligence.risk_signals.create') ?? false;
    }

    public function rules(): array
    {
        return [
            'signal_key' => ['required', 'string', 'min:16', 'max:180'],
            'signal_type' => ['required', Rule::in(['attendance', 'learning', 'engagement', 'multi_factor'])],
            'score_basis_points' => ['required', 'integer', 'between:0,10000'],
            'factor_evidence' => ['required', 'array', 'min:1', 'max:4'],
            'factor_evidence.*' => ['required', 'array'],
            'explanation_version' => ['required', 'string', 'max:48'],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'expires_at' => ['required', 'date', 'after:now'],
        ];
    }
}
