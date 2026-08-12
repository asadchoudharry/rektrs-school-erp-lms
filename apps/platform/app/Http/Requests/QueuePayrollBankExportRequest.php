<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class QueuePayrollBankExportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('operations.payroll.exports.generate') ?? false;
    }

    public function rules(): array
    {
        return [
            'export_key' => ['required', 'string', 'min:16', 'max:180'],
            'bank_profile_reference' => ['required', 'string', 'max:120'],
            'format' => ['required', Rule::in(['csv', 'xlsx', 'sif', 'bank_api'])],
            'purpose' => ['required', 'string', 'max:180'],
            'input_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ];
    }
}
