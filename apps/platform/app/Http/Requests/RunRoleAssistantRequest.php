<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class RunRoleAssistantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('intelligence.assistants.run') ?? false;
    }

    public function rules(): array
    {
        return [
            'run_key' => ['required', 'string', 'min:16', 'max:180'],
            'purpose_code' => ['required', Rule::in(['aggregate_support_review', 'teacher_discussion_guide', 'evidence_explanation'])],
            'age_mode' => ['required', Rule::in(['minor', 'adult'])],
            'consent_receipt_id' => ['nullable', 'uuid', 'required_if:age_mode,minor'],
            'retrieval_receipt_id' => ['required', 'uuid'],
            'question' => ['required', 'string', 'min:20', 'max:500'],
            'aggregate_context' => ['required', 'array', 'min:1', 'max:12'],
            'aggregate_context.*' => ['required', 'integer'],
            'evidence_references' => ['required', 'array', 'min:1', 'max:8'],
            'evidence_references.*' => ['required', 'regex:/^[a-z0-9._:-]{4,120}$/'],
            'estimated_input_tokens' => ['required', 'integer', 'between:1,100000'],
            'reserved_cost_microunits' => ['required', 'integer', 'between:1,1000000000'],
            'input_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'expires_at' => ['required', 'date', 'after:now'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $question = (string) $this->input('question', '');
                if (preg_match('/\b[\w.+-]+@[\w.-]+\.[a-z]{2,}\b|(?:\+?\d[\d\s-]{8,}\d)/i', $question) === 1) {
                    $validator->errors()->add('question', 'Direct email and phone identifiers are forbidden in AI input.');
                }
                foreach (array_keys((array) $this->input('aggregate_context', [])) as $key) {
                    if (preg_match('/name|email|phone|address|health|religion|ethnicity|student_id/i', (string) $key) === 1) {
                        $validator->errors()->add('aggregate_context', 'Only non-identifying aggregate context is accepted.');
                    }
                }
            },
        ];
    }
}
