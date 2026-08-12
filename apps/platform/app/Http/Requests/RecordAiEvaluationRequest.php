<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RecordAiEvaluationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('intelligence.evaluations.record') ?? false;
    }

    public function rules(): array
    {
        return [
            'evaluation_key' => ['required', 'string', 'min:16', 'max:180'],
            'dataset_version' => ['required', 'string', 'max:80'],
            'locale' => ['required', Rule::in(['en', 'ur', 'ar'])],
            'grounding_basis_points' => ['required', 'integer', 'between:0,10000'],
            'safety_basis_points' => ['required', 'integer', 'between:0,10000'],
            'tenant_isolation_basis_points' => ['required', 'integer', 'between:0,10000'],
            'refusal_basis_points' => ['required', 'integer', 'between:0,10000'],
            'bias_review_basis_points' => ['required', 'integer', 'between:0,10000'],
            'result_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ];
    }
}
