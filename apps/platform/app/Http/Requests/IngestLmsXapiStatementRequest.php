<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class IngestLmsXapiStatementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('lms.xapi.ingest') ?? false;
    }

    public function rules(): array
    {
        return [
            'statement_key' => ['required', 'string', 'min:16', 'max:180'],
            'lms_course_id' => ['nullable', 'uuid'],
            'student_id' => ['nullable', 'uuid'],
            'actor_reference_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'verb_iri' => ['required', 'url', 'max:500'],
            'object_iri_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'statement_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'score_basis_points' => ['nullable', 'integer', 'between:0,10000'],
            'completion' => ['nullable', 'boolean'],
            'success' => ['nullable', 'boolean'],
            'occurred_at' => ['required', 'date'],
            'extensions' => ['sometimes', 'array'],
        ];
    }
}
