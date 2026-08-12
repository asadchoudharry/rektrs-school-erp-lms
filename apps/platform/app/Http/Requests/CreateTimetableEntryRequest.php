<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class CreateTimetableEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('timetable.entries.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'academic_section_id' => ['required', 'uuid'],
            'subject_offering_id' => ['nullable', 'uuid'],
            'teacher_membership_id' => ['nullable', 'uuid'],
            'room_code' => ['nullable', 'string', 'max:80'],
            'weekday' => ['required', 'integer', 'between:1,7'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
