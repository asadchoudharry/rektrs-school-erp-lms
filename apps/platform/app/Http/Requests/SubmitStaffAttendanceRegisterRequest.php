<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SubmitStaffAttendanceRegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('staff_attendance.registers.submit') ?? false;
    }

    public function rules(): array
    {
        return [
            'attendance_on' => ['required', 'date'],
            'scope' => ['sometimes', Rule::in(['daily', 'shift'])],
            'entries' => ['required', 'array', 'min:1', 'max:5000'],
            'entries.*.tenant_membership_id' => ['required', 'uuid', 'distinct:strict'],
            'entries.*.status' => [
                'required',
                Rule::in(['present', 'absent', 'late', 'excused', 'leave', 'remote']),
            ],
            'entries.*.source' => [
                'sometimes',
                Rule::in(['manual', 'qr', 'barcode', 'biometric', 'offline_sync']),
            ],
            'entries.*.source_event_id' => ['nullable', 'string', 'max:120'],
            'entries.*.late_minutes' => ['sometimes', 'integer', 'between:0,1440'],
            'entries.*.worked_minutes' => ['nullable', 'integer', 'between:0,1440'],
            'entries.*.reason' => ['nullable', 'string', 'max:250'],
            'entries.*.recorded_at' => ['nullable', 'date'],
        ];
    }
}
