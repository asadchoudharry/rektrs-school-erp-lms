<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class TransitionFrontOfficeVisitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('operations.front_office.visits.transition') ?? false;
    }

    public function rules(): array
    {
        return [
            'to_status' => ['required', Rule::in(['checked_in', 'checked_out'])],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ];
    }
}
