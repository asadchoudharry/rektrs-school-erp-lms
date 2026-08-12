<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class DecidePayrollRunRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('operations.payroll.approve') ?? false;
    }

    public function rules(): array
    {
        return ['decision' => ['required', Rule::in(['approved', 'rejected'])]];
    }
}
