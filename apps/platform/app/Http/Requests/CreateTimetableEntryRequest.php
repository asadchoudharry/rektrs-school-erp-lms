<?php

namespace App\Http\Requests;

use App\Domain\AcademicOperations\Support\ExamAssessmentScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CreateTimetableEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('timetable.entries.manage') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $scope = app(ExamAssessmentScope::class);

        return [
            'academic_section_id' => ['bail', 'required', 'uuid', Rule::exists('academic_sections', 'id')->where(fn (Builder $query) => $query->whereIn('academic_sections.id', $scope->sections()->select('academic_sections.id')))],
            'subject_offering_id' => ['bail', 'nullable', 'uuid', Rule::exists('subject_offerings', 'id')->where(fn (Builder $query) => $query->whereIn('subject_offerings.id', $scope->offerings()->select('subject_offerings.id')))],
            'teacher_membership_id' => ['nullable', 'uuid'],
            'room_code' => ['nullable', 'string', 'max:80'],
            'weekday' => ['required', 'integer', 'between:1,7'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
