<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class LinkSisPortalIdentityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('sis.portals.manage') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'uuid'],
            'role_type' => ['required', Rule::in(['student', 'guardian'])],
            'student_id' => ['nullable', 'uuid', 'required_if:role_type,student', 'prohibited_if:role_type,guardian'],
            'guardian_id' => ['nullable', 'uuid', 'required_if:role_type,guardian', 'prohibited_if:role_type,student'],
        ];
    }
}
