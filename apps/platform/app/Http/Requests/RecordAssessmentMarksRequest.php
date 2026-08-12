<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RecordAssessmentMarksRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('exams.marks.enter') ?? false;
    }

    public function rules(): array
    {
        return [
            'results' => ['required', 'array', 'min:1', 'max:2000'],
            'results.*.enrollment_id' => ['required', 'uuid', 'distinct:strict'],
            'results.*.marks' => [
                'required_unless:results.*.attendance_status,absent',
                'nullable',
                'string',
                'regex:/^\d{1,6}(?:\.\d{1,2})?$/',
            ],
            'results.*.attendance_status' => [
                'required',
                Rule::in(['present', 'absent', 'excused']),
            ],
            'results.*.teacher_remark' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
