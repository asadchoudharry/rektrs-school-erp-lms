<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class PreparePayrollRunRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('operations.payroll.prepare') ?? false;
    }

    public function rules(): array
    {
        return [
            'run_key' => ['required', 'string', 'min:16', 'max:180'],
            'input_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'entries' => ['required', 'array', 'min:1', 'max:5000'],
            'entries.*.employee_id' => ['required', 'uuid'],
            'entries.*.gross_minor' => ['required', 'integer', 'min:0', 'max:9000000000000'],
            'entries.*.deduction_minor' => ['required', 'integer', 'min:0', 'max:9000000000000'],
            'entries.*.net_minor' => ['required', 'integer', 'min:0', 'max:9000000000000'],
            'entries.*.earning_lines' => ['sometimes', 'array'],
            'entries.*.deduction_lines' => ['sometimes', 'array'],
            'entries.*.calculation_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ];
    }
}
