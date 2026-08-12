<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class EnrollLmsStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('lms.enrollments.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'student_id' => ['required', 'uuid'],
            'cohort_key' => ['nullable', 'string', 'max:120'],
            'enrollment_key' => ['required', 'string', 'min:16', 'max:160'],
        ];
    }
}
