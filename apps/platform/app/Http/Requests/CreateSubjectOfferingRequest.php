<?php

namespace App\Http\Requests;

use App\Contracts\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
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
        $sessionId = $this->input('academic_session_id');
        $sectionId = $this->input('academic_section_id');
        $subjectRules = ['bail', 'required', 'uuid'];

        // Do not send malformed scope values to PostgreSQL UUID comparisons.
        if (is_string($sessionId) && Str::isUuid($sessionId) && is_string($sectionId) && Str::isUuid($sectionId)) {
            $subjectRules[] = Rule::unique('subject_offerings', 'subject_id')
                ->where('tenant_id', app(TenantContext::class)->tenantId())
                ->where('academic_session_id', $this->input('academic_session_id'))
                ->where('academic_section_id', $this->input('academic_section_id'));
        }

        return [
            'academic_session_id' => ['bail', 'required', 'uuid'],
            'academic_section_id' => ['bail', 'required', 'uuid'],
            'subject_id' => $subjectRules,
            'credits' => ['nullable', 'numeric', 'min:0', 'max:9999.99', 'decimal:0,2'],
        ];
    }
}
