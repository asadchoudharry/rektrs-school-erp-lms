<?php

namespace App\Http\Requests;

use App\Contracts\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ConvertAcceptedAdmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && $user->can('admissions.applications.decide')
            && $user->can('sis.students.enroll')
            && $user->can('finance.family_accounts.manage');
    }

    /** @return array<string, mixed> */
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
            'family_account_number_sequence_id' => ['required', 'uuid', $tenantSequence('FAMILY_ACCOUNT')],
            'period_key' => ['required', 'regex:/^[0-9A-Z_.-]{4,24}$/'],
            'student_number' => ['prohibited'],
            'household_number' => ['prohibited'],
            'account_number' => ['prohibited'],
            'date_of_birth' => ['prohibited'],
            'currency' => ['prohibited'],
            'household_id' => ['prohibited'],
            'student_id' => ['prohibited'],
            'family_account_id' => ['prohibited'],
            'student_given_name' => ['required', 'string', 'max:100'],
            'student_middle_name' => ['nullable', 'string', 'max:100'],
            'student_family_name' => ['nullable', 'string', 'max:100'],
            'guardian_given_name' => ['required', 'string', 'max:100'],
            'guardian_family_name' => ['nullable', 'string', 'max:100'],
            'guardian_relationship' => ['required', 'string', 'max:60'],
            'guardian_financial_responsibility' => ['sometimes', 'boolean'],
            'guardian_can_pick_up' => ['sometimes', 'boolean'],
            'primary_language' => ['nullable', 'string', 'max:12'],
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
            'admitted_on' => ['required', 'date_format:Y-m-d'],
            'roll_number' => ['nullable', 'string', 'max:60'],
        ];
    }
}
