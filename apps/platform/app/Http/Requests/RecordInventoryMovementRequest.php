<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RecordInventoryMovementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('operations.inventory.movements.post') ?? false;
    }

    public function rules(): array
    {
        return [
            'movement_key' => ['required', 'string', 'min:16', 'max:180'],
            'movement_type' => ['required', Rule::in(['receipt', 'issue', 'return', 'transfer_out', 'positive_adjustment', 'negative_adjustment'])],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'purpose_code' => ['required', 'string', 'max:80'],
            'custodian_type' => ['nullable', Rule::in(['student', 'employee', 'department', 'class', 'store'])],
            'custodian_id' => ['nullable', 'uuid', 'required_with:custodian_type'],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'posted_at' => ['nullable', 'date'],
        ];
    }
}
