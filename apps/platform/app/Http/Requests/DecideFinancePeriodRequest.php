<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class DecideFinancePeriodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('finance.accounting_periods.close') ?? false;
    }

    public function rules(): array
    {
        return ['decision' => ['required', Rule::in(['approved', 'rejected'])]];
    }
}
