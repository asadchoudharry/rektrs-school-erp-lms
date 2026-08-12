<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PostLibraryFineEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('operations.library.fines.post') ?? false;
    }

    public function rules(): array
    {
        return [
            'entry_key' => ['required', 'string', 'min:16', 'max:180'],
            'entry_type' => ['required', Rule::in(['charge', 'waiver', 'payment'])],
            'amount_minor' => ['required', 'integer', 'between:-9000000000000,9000000000000', 'not_in:0'],
            'currency' => ['required', 'string', 'size:3'],
            'reason_code' => ['required', 'string', 'max:80'],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ];
    }
}
