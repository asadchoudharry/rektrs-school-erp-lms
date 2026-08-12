<?php

namespace App\Http\Requests;

use App\Contracts\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PostFamilyInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('finance.invoices.post') ?? false;
    }

    public function rules(): array
    {
        $context = app(TenantContext::class);
        $tenantId = $context->tenantId();
        $institutionId = $context->institutionId();

        return [
            'student_id' => [
                'nullable',
                'uuid',
                Rule::exists('students', 'id')->where(
                    fn ($query) => $query
                        ->where('tenant_id', $tenantId)
                        ->where('institution_id', $institutionId),
                ),
            ],
            'admission_application_id' => [
                'nullable',
                'uuid',
                Rule::exists('admission_applications', 'id')->where(
                    fn ($query) => $query
                        ->where('tenant_id', $tenantId)
                        ->where('institution_id', $institutionId),
                ),
            ],
            'number_sequence_id' => [
                'required',
                'uuid',
                Rule::exists('tenant_number_sequences', 'id')->where(
                    fn ($query) => $query
                        ->where('tenant_id', $tenantId)
                        ->where('sequence_code', 'FINANCE_INVOICE')
                        ->where('scope_type', 'institution')
                        ->where('scope_id', $institutionId)
                        ->where('status', 'active'),
                ),
            ],
            'period_key' => ['required', 'regex:/^[0-9A-Z_.-]{4,24}$/'],
            'currency' => ['required', 'string', 'size:3'],
            'issued_on' => ['required', 'date'],
            'due_on' => ['required', 'date', 'after_or_equal:issued_on'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.fee_plan_line_id' => [
                'nullable',
                'uuid',
                Rule::exists('fee_plan_lines', 'id')->where(
                    fn ($query) => $query->where('tenant_id', $tenantId),
                ),
            ],
            'lines.*.line_code' => ['required', 'string', 'max:48'],
            'lines.*.description' => ['required', 'string', 'max:250'],
            'lines.*.quantity_scaled' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
            'lines.*.unit_amount_minor' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'lines.*.discount_minor' => ['sometimes', 'integer', 'min:0', 'max:1000000000'],
            'lines.*.tax_minor' => ['sometimes', 'integer', 'min:0', 'max:1000000000'],
        ];
    }
}
