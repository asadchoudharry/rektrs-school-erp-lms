<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CreateSubjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('academics.sessions.manage') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/'],
            'name' => ['required', 'string', 'max:140'],
            'subject_type' => ['required', Rule::in(['theory', 'practical'])],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ];
    }
}
