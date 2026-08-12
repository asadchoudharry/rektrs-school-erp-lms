<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class QueueFinanceReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('finance.receipts.generate') ?? false;
    }

    public function rules(): array
    {
        return [
            'format' => ['required', Rule::in(['pdf', 'thermal'])],
            'locale' => ['sometimes', Rule::in(['en', 'ur', 'ar'])],
            'purpose' => ['required', 'string', 'min:5', 'max:250'],
        ];
    }
}
