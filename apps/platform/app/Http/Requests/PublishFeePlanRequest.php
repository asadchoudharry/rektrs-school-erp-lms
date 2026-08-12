<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PublishFeePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('finance.fee_plans.publish') ?? false;
    }

    public function rules(): array
    {
        return [
            'operation' => ['required', Rule::in(['stage', 'publish'])],
            'academic_class_id' => ['nullable', 'uuid'],
            'name' => ['required', 'string', 'max:160'],
            'code' => ['required', 'string', 'max:48'],
            'currency' => ['required', 'string', 'size:3'],
            'billing_frequency' => ['required', Rule::in(['one_time', 'monthly', 'term', 'annual', 'custom'])],
            'version' => ['sometimes', 'integer', 'min:1'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.fee_code' => ['required', 'string', 'max:48', 'distinct:strict'],
            'lines.*.name' => ['required', 'string', 'max:160'],
            'lines.*.amount_minor' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'lines.*.due_on' => ['nullable', 'date'],
            'lines.*.refundable' => ['sometimes', 'boolean'],
            'lines.*.optional' => ['sometimes', 'boolean'],
            'lines.*.tax_profile' => ['nullable', 'array'],
        ];
    }
}
