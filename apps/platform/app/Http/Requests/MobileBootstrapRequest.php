<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class MobileBootstrapRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('mobile.bootstrap.read') ?? false;
    }

    public function rules(): array
    {
        return [
            'role' => ['required', Rule::in(['student', 'guardian', 'teacher'])],
        ];
    }
}
