<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class CreateSubjectOfferingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('academics.sessions.manage') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'academic_session_id' => ['bail', 'required', 'uuid'],
            'academic_section_id' => ['bail', 'required', 'uuid'],
            'subject_id' => ['bail', 'required', 'uuid'],
            'credits' => ['nullable', 'numeric', 'min:0', 'max:9999.99', 'decimal:0,2'],
        ];
    }
}
