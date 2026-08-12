<?php

namespace App\Http\Requests;

use App\Contracts\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SubmitAdmissionApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('admissions.applications.create') ?? false;
    }

    public function rules(): array
    {
        $context = app(TenantContext::class);
        $tenantId = $context->tenantId();
        $institutionId = $context->institutionId();

        return [
            'admission_campaign_id' => [
                'nullable',
                'uuid',
                Rule::exists('admission_campaigns', 'id')->where(
                    fn ($query) => $query
                        ->where('tenant_id', $tenantId)
                        ->where('institution_id', $institutionId),
                ),
            ],
            'academic_program_id' => [
                'nullable',
                'uuid',
                Rule::exists('academic_programs', 'id')->where(
                    fn ($query) => $query
                        ->where('tenant_id', $tenantId)
                        ->where('institution_id', $institutionId),
                ),
            ],
            'academic_class_id' => [
                'nullable',
                'uuid',
                Rule::exists('academic_classes', 'id')->where(
                    fn ($query) => $query->where('tenant_id', $tenantId),
                ),
            ],
            'number_sequence_id' => [
                'required',
                'uuid',
                Rule::exists('tenant_number_sequences', 'id')->where(
                    fn ($query) => $query
                        ->where('tenant_id', $tenantId)
                        ->where('sequence_code', 'ADMISSION_APPLICATION')
                        ->where('scope_type', 'institution')
                        ->where('scope_id', $institutionId)
                        ->where('status', 'active'),
                ),
            ],
            'period_key' => ['required', 'regex:/^[0-9A-Z_.-]{4,24}$/'],
            'application_number' => ['prohibited'],
            'applicant_name' => ['required', 'string', 'max:160'],
            'date_of_birth' => ['required', 'date_format:Y-m-d', 'before:today'],
            'guardian_name' => ['required', 'string', 'max:160'],
            'guardian_email' => ['nullable', 'email:rfc', 'max:254'],
            'guardian_phone' => ['required', 'string', 'max:32'],
            'source' => ['sometimes', Rule::in(['online', 'walk_in', 'referral', 'campaign', 'import'])],
            'document_checklist' => ['sometimes', 'array', 'max:40'],
            'document_checklist.*.code' => ['required_with:document_checklist', 'string', 'max:64'],
            'document_checklist.*.status' => ['required_with:document_checklist', Rule::in(['missing', 'received', 'verified'])],
        ];
    }
}
