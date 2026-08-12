<?php

namespace App\Http\Requests;

use App\Contracts\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RecordFamilyPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('finance.payments.collect') ?? false;
    }

    public function rules(): array
    {
        $tenantId = app(TenantContext::class)->tenantId();
        $institutionId = app(TenantContext::class)->institutionId();

        return [
            'number_sequence_id' => [
                'required',
                'uuid',
                Rule::exists('tenant_number_sequences', 'id')->where(
                    fn ($query) => $query
                        ->where('tenant_id', $tenantId)
                        ->where('sequence_code', 'FINANCE_RECEIPT')
                        ->where('scope_type', 'institution')
                        ->where('scope_id', $institutionId)
                        ->where('status', 'active'),
                ),
            ],
            'period_key' => ['required', 'regex:/^[0-9A-Z_.-]{4,24}$/'],
            'provider' => ['required', 'string', 'max:48'],
            'provider_reference' => ['nullable', 'string', 'max:160'],
            'channel' => ['required', Rule::in(['cash', 'bank', 'card', 'cheque', 'gateway', 'wallet', 'offline_proof'])],
            'currency' => ['required', 'string', 'size:3'],
            'amount_minor' => ['required', 'integer', 'min:1'],
            'received_at' => ['nullable', 'date'],
            'allocations' => ['sometimes', 'array', 'max:100'],
            'allocations.*.finance_document_id' => ['required', 'uuid', 'distinct:strict'],
            'allocations.*.amount_minor' => ['required', 'integer', 'min:1'],
        ];
    }
}
