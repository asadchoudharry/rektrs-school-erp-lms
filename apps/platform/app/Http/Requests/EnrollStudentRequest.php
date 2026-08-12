<?php

namespace App\Http\Requests;

use App\Contracts\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class EnrollStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('sis.students.enroll') ?? false;
    }

    public function rules(): array
    {
        $context = app(TenantContext::class);
        $tenantId = $context->tenantId();
        $tenantSequence = fn (string $code) => Rule::exists('tenant_number_sequences', 'id')->where(
            fn ($query) => $query
                ->where('tenant_id', $tenantId)
                ->where('sequence_code', $code)
                ->where('scope_type', 'tenant')
                ->where('scope_id', $tenantId)
                ->where('status', 'active'),
        );

        return [
            'student_number_sequence_id' => ['required', 'uuid', $tenantSequence('STUDENT')],
            'household_number_sequence_id' => ['required', 'uuid', $tenantSequence('HOUSEHOLD')],
            'period_key' => ['required', 'regex:/^[0-9A-Z_.-]{4,24}$/'],
            'student_number' => ['prohibited'],
            'household_number' => ['prohibited'],
            'student_id' => ['prohibited'],
            'household_id' => ['prohibited'],
            'guardian_id' => ['prohibited'],
            'enrollment_id' => ['prohibited'],
            'given_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'family_name' => ['nullable', 'string', 'max:100'],
            'date_of_birth' => ['required', 'date_format:Y-m-d', 'before:today'],
            'gender' => ['nullable', 'string', 'max:40'],
            'student_email' => ['nullable', 'email:rfc', 'max:254'],
            'student_phone' => ['nullable', 'string', 'max:40'],
            'admitted_on' => ['required', 'date_format:Y-m-d'],
            'household_name' => ['required', 'string', 'max:180'],
            'primary_language' => ['nullable', 'string', 'max:12'],
            'guardian_given_name' => ['required', 'string', 'max:100'],
            'guardian_family_name' => ['nullable', 'string', 'max:100'],
            'guardian_email' => ['nullable', 'required_without:guardian_phone', 'email:rfc', 'max:254'],
            'guardian_phone' => ['nullable', 'required_without:guardian_email', 'string', 'max:40'],
            'guardian_relationship' => ['required', 'string', 'max:60'],
            'guardian_financial_responsibility' => ['sometimes', 'boolean'],
            'guardian_can_pick_up' => ['sometimes', 'boolean'],
            'academic_section_id' => [
                'required',
                'uuid',
                Rule::exists('academic_sections', 'id')->where(
                    fn ($query) => $query
                        ->where('tenant_id', $tenantId)
                        ->where('campus_id', $context->campusId())
                        ->where('status', 'active'),
                ),
            ],
            'roll_number' => ['nullable', 'string', 'max:60'],
        ];
    }
}
