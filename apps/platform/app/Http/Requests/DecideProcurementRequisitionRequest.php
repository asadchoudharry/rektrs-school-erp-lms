<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class DecideProcurementRequisitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('operations.procurement.requisitions.decide') ?? false;
    }

    public function rules(): array
    {
        return ['decision' => ['required', Rule::in(['approved', 'rejected'])]];
    }
}
