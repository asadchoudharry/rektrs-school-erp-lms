<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class CloseStudentLifecycleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $ability = str_ends_with($this->route()?->getName() ?? '', 'graduations.store')
            ? 'sis.students.graduate'
            : 'sis.students.withdraw';

        return $this->user()?->can($ability) ?? false;
    }

    public function rules(): array
    {
        return [
            'expected_enrollment_id' => ['required', 'uuid'],
            'expected_enrollment_version' => ['required', 'integer', 'min:1'],
            'effective_on' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:250'],
        ];
    }
}
