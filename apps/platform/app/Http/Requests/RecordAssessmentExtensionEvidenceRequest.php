<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RecordAssessmentExtensionEvidenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('exams.assessment_extensions.record') ?? false;
    }

    public function rules(): array
    {
        return [
            'enrollment_id' => ['required', 'uuid'],
            'competency_code' => ['nullable', 'string', 'max:80'],
            'achievement_level' => ['nullable', 'string', 'max:40'],
            'evidence' => ['sometimes', 'array'],
            'attempt_number' => ['nullable', 'integer', 'between:1,100'],
            'status' => [
                'nullable',
                Rule::in(['started', 'submitted', 'graded', 'invalidated']),
            ],
            'started_at' => ['nullable', 'date'],
            'submitted_at' => ['nullable', 'date'],
            'score_scaled' => ['nullable', 'integer', 'min:0'],
            'proctor_evidence_hash' => ['nullable', 'string', 'size:64'],
            'submission_hash' => ['nullable', 'string', 'size:64'],
            'timing_evidence' => ['sometimes', 'array'],
        ];
    }
}
