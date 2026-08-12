<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SubmitAttendanceRegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('attendance.registers.submit') ?? false;
    }

    public function rules(): array
    {
        return [
            'academic_section_id' => ['required', 'uuid'],
            'subject_offering_id' => ['nullable', 'uuid'],
            'timetable_entry_id' => ['nullable', 'uuid'],
            'attendance_on' => ['required', 'date'],
            'scope' => ['required', Rule::in(['daily', 'period', 'subject'])],
            'entries' => ['required', 'array', 'min:1', 'max:2000'],
            'entries.*.enrollment_id' => [
                'required',
                'uuid',
                'distinct:strict',
            ],
            'entries.*.status' => [
                'required',
                Rule::in(['present', 'absent', 'late', 'excused', 'leave', 'remote']),
            ],
            'entries.*.source' => [
                'sometimes',
                Rule::in(['manual', 'qr', 'barcode', 'biometric', 'offline_sync', 'transport']),
            ],
            'entries.*.source_event_id' => ['nullable', 'string', 'max:120'],
            'entries.*.late_minutes' => ['sometimes', 'integer', 'between:0,1440'],
            'entries.*.reason' => ['nullable', 'string', 'max:250'],
            'entries.*.recorded_at' => ['nullable', 'date'],
        ];
    }
}
