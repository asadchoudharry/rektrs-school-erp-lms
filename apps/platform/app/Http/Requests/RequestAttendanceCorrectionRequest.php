<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RequestAttendanceCorrectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('attendance.corrections.request') ?? false;
    }

    public function rules(): array
    {
        return [
            'to_status' => [
                'required',
                Rule::in(['present', 'absent', 'late', 'excused', 'leave', 'remote']),
            ],
            'reason' => ['required', 'string', 'min:5', 'max:250'],
        ];
    }
}
