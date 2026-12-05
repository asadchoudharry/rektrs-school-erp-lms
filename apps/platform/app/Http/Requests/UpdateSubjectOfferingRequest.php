<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateSubjectOfferingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('academics.sessions.manage') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'credits' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999.99', 'decimal:0,2'],
            'status' => ['sometimes', 'required', 'in:active,inactive'],
        ];
    }
}
