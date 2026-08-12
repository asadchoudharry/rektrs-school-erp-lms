<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class TransferStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('sis.students.transfer') ?? false;
    }

    public function rules(): array
    {
        return [
            'expected_enrollment_id' => ['required', 'uuid'],
            'expected_enrollment_version' => ['required', 'integer', 'min:1'],
            'target_campus_id' => ['required', 'uuid'],
            'target_academic_session_id' => ['required', 'uuid'],
            'target_academic_section_id' => ['required', 'uuid'],
            'effective_on' => ['required', 'date'],
            'roll_number' => ['nullable', 'string', 'max:60'],
            'reason' => ['required', 'string', 'max:250'],
        ];
    }
}
