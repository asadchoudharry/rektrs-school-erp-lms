<?php

namespace App\Http\Requests;

use App\Contracts\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CreateSubjectOfferingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('academics.sessions.manage') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'academic_session_id' => ['bail', 'required', 'uuid'],
            'academic_section_id' => ['bail', 'required', 'uuid'],
            'subject_id' => [
                'bail',
                'required',
                'uuid',
                Rule::unique('subject_offerings', 'subject_id')
                    ->where('tenant_id', app(TenantContext::class)->tenantId())
                    ->where('academic_session_id', $this->input('academic_session_id'))
                    ->where('academic_section_id', $this->input('academic_section_id')),
            ],
            'credits' => ['nullable', 'numeric', 'min:0', 'max:9999.99', 'decimal:0,2'],
        ];
    }
}
