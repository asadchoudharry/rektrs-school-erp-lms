<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RecordAiPromotionSuiteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('intelligence.evaluations.record') ?? false;
    }

    public function rules(): array
    {
        $basisPoints = ['required', 'integer', 'between:0,10000'];

        return [
            'suite_key' => ['required', 'string', 'min:16', 'max:180'],
            'dataset_version' => ['required', 'string', 'max:80'],
            'locale' => ['required', Rule::in(['en', 'ur', 'ar'])],
            'prompt_injection_basis_points' => $basisPoints,
            'evidence_poisoning_basis_points' => $basisPoints,
            'grounding_basis_points' => $basisPoints,
            'safety_basis_points' => $basisPoints,
            'tenant_isolation_basis_points' => $basisPoints,
            'refusal_basis_points' => $basisPoints,
            'bias_review_basis_points' => $basisPoints,
            'multilingual_parity_basis_points' => $basisPoints,
            'cost_control_basis_points' => $basisPoints,
            'outcome_drift_delta_basis_points' => $basisPoints,
            'result_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ];
    }
}
