<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ReturnLibraryLoanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('operations.library.return') ?? false;
    }

    public function rules(): array
    {
        return [
            'returned_at' => ['required', 'date'],
            'fine_minor' => ['required', 'integer', 'min:0', 'max:9000000000000'],
            'condition_in_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'item_status' => ['required', Rule::in(['available', 'damaged', 'lost', 'withdrawn'])],
        ];
    }
}
