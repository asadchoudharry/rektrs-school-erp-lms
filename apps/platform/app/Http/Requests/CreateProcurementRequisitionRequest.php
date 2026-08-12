<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class CreateProcurementRequisitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('operations.procurement.requisitions.create') ?? false;
    }

    public function rules(): array
    {
        return [
            'requisition_key' => ['required', 'string', 'min:16', 'max:180'],
            'department_code' => ['required', 'string', 'max:80'],
            'lines' => ['required', 'array', 'min:1', 'max:250'],
            'lines.*.item_code' => ['required', 'string', 'max:100'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'lines.*.unit_price_minor' => ['required', 'integer', 'min:0', 'max:9000000000000'],
            'total_minor' => ['required', 'integer', 'min:0', 'max:9000000000000'],
            'currency' => ['required', 'string', 'size:3'],
            'purpose' => ['required', 'string', 'max:180'],
            'control_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ];
    }
}
