<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class QueueAcademicReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('academic_reports.export') ?? false;
    }

    public function rules(): array
    {
        return [
            'report_type' => [
                'required',
                Rule::in([
                    'attendance_register',
                    'attendance_threshold',
                    'class_timetable',
                    'teacher_timetable',
                    'marksheet',
                    'report_card',
                    'transcript',
                    'merit_list',
                ]),
            ],
            'format' => ['required', Rule::in(['pdf', 'xlsx', 'csv'])],
            'purpose' => ['required', 'string', 'max:180'],
            'filters' => ['required', 'array'],
            'filters.academic_session_id' => ['required', 'uuid'],
            'filters.academic_section_id' => ['nullable', 'uuid'],
            'filters.exam_id' => ['nullable', 'uuid'],
            'filters.from' => ['nullable', 'date'],
            'filters.to' => ['nullable', 'date', 'after_or_equal:filters.from'],
        ];
    }
}
