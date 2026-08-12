<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AuthorizeAiRetrievalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('intelligence.retrieval.approve') ?? false;
    }

    public function rules(): array
    {
        return [
            'receipt_key' => ['required', 'string', 'min:16', 'max:180'],
            'purpose_code' => ['required', Rule::in(['aggregate_support_review', 'teacher_discussion_guide', 'evidence_explanation'])],
            'source_type' => ['required', Rule::in(['analytics_snapshot', 'warehouse_view', 'approved_policy'])],
            'evidence_references' => ['required', 'array', 'min:1', 'max:8'],
            'evidence_references.*' => ['required', 'regex:/^[a-z0-9._:-]{4,120}$/'],
            'aggregate_context_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'cohort_size' => ['required', 'integer', 'min:20', 'max:10000000'],
            'direct_identifier_count' => ['required', 'integer', 'size:0'],
            'foreign_tenant_record_count' => ['required', 'integer', 'size:0'],
            'citation_count' => ['required', 'integer', 'min:1', 'max:8'],
            'expires_at' => ['required', 'date', 'after:now'],
        ];
    }
}
