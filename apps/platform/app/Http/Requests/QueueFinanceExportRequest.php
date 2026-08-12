<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class QueueFinanceExportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('finance.exports.generate') ?? false;
    }

    public function rules(): array
    {
        return [
            'export_type' => ['required', Rule::in([
                'family_ledger',
                'receivables',
                'payments',
                'gateway_reconciliation',
                'accounting_period',
            ])],
            'format' => ['required', Rule::in(['csv', 'xlsx', 'pdf'])],
            'purpose' => ['required', 'string', 'min:5', 'max:250'],
            'filters' => ['sometimes', 'array'],
        ];
    }
}
