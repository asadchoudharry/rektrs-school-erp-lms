<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class DecideFinanceAdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canAny([
            'finance.concessions.decide',
            'finance.refunds.decide',
        ]) ?? false;
    }

    public function rules(): array
    {
        return ['decision' => ['required', Rule::in(['approved', 'rejected'])]];
    }
}
