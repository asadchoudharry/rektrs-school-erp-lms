<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CreateLibraryReservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('operations.library.reservations.create') ?? false;
    }

    public function rules(): array
    {
        return [
            'borrower_type' => ['required', Rule::in(['student', 'employee', 'external_member'])],
            'borrower_id' => ['required', 'uuid'],
            'reservation_key' => ['required', 'string', 'min:16', 'max:180'],
        ];
    }
}
