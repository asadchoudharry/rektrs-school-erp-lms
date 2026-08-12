<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class RequestTimetableSubstitutionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('timetable.substitutions.request') ?? false;
    }

    public function rules(): array
    {
        return [
            'occurs_on' => ['required', 'date'],
            'replacement_teacher_membership_id' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'min:5', 'max:250'],
        ];
    }
}
