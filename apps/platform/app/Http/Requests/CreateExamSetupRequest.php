<?php

namespace App\Http\Requests;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\AcademicOperations\Support\ExamAssessmentScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CreateExamSetupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('exams.setup.manage') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $scope = app(ExamAssessmentScope::class);

        return [
            'name' => ['required', 'string', 'max:160'],
            'code' => ['required', 'string', 'max:60'],
            'exam_type' => [
                'required',
                Rule::in(['term', 'weekly', 'board', 'cbse', 'online', 'practical']),
            ],
            'board_code' => ['nullable', 'string', 'max:40'],
            'grade_scale_id' => [
                'nullable',
                'uuid',
                Rule::exists('grade_scales', 'id')
                    ->where(fn (Builder $query) => $query
                        ->where('tenant_id', app(TenantContext::class)->tenantId())
                        ->where('institution_id', app(TenantContext::class)->institutionId())),
            ],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'weight_basis_points' => ['sometimes', 'integer', 'between:1,10000'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'assessments' => ['required', 'array', 'min:1', 'max:500'],
            'assessments.*.academic_section_id' => [
                'bail',
                'required',
                'uuid',
                Rule::exists('academic_sections', 'id')
                    ->where(fn (Builder $query) => $query->whereIn('academic_sections.id', $scope->sections()->select('academic_sections.id'))),
            ],
            'assessments.*.subject_offering_id' => [
                'bail',
                'required',
                'uuid',
                'distinct:ignore_case',
                Rule::exists('subject_offerings', 'id')
                    ->where(fn (Builder $query) => $query->whereIn('subject_offerings.id', $scope->offerings()->select('subject_offerings.id'))),
            ],
            'assessments.*.title' => ['required', 'string', 'max:160'],
            'assessments.*.maximum_marks' => ['required', 'regex:/^\d{1,6}(?:\.\d{1,2})?$/'],
            'assessments.*.pass_marks' => ['required', 'regex:/^\d{1,6}(?:\.\d{1,2})?$/'],
            'assessments.*.weight_basis_points' => ['sometimes', 'integer', 'between:1,10000'],
            'assessments.*.starts_at' => ['nullable', 'date'],
            'assessments.*.ends_at' => ['nullable', 'date'],
            'assessments.*.room_code' => ['nullable', 'string', 'max:80'],
            'assessments.*.extension.type' => ['sometimes', Rule::in(['cbse', 'online'])],
            'assessments.*.extension.provider_code' => ['nullable', 'string', 'max:80'],
            'assessments.*.extension.configuration' => ['sometimes', 'array'],
        ];
    }
}
