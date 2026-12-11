<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class RequestStudentProfileCorrectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('sis.students.profile.correct') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'expected_student_version' => ['required', 'integer', 'min:1'],
            'guardian_id' => ['nullable', 'uuid'],
            'expected_guardian_version' => ['nullable', 'required_with:guardian_id', 'integer', 'min:1'],
            'expected_household_version' => ['nullable', 'integer', 'min:1'],
            'changes' => ['required', 'array', 'min:1', 'max:10'],
            'changes.given_name' => ['sometimes', 'string', 'max:100'],
            'changes.middle_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'changes.family_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'changes.date_of_birth' => ['sometimes', 'date_format:Y-m-d', 'before:today'],
            'changes.gender' => ['sometimes', 'nullable', 'string', 'max:40'],
            'changes.student_email' => ['sometimes', 'nullable', 'email:rfc', 'max:254'],
            'changes.student_phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'changes.guardian_given_name' => ['sometimes', 'string', 'max:100'],
            'changes.guardian_family_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'changes.guardian_email' => ['sometimes', 'nullable', 'email:rfc', 'max:254'],
            'changes.guardian_phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'changes.household_name' => ['sometimes', 'string', 'max:180'],
            'changes.primary_language' => ['sometimes', 'nullable', 'string', 'max:12'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'student_number' => ['prohibited'],
            'household_number' => ['prohibited'],
            'changes.student_number' => ['prohibited'],
            'changes.household_number' => ['prohibited'],
            'changes.status' => ['prohibited'],
            'changes.profile_version' => ['prohibited'],
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function ($validator): void {
            $allowed = [
                'given_name', 'middle_name', 'family_name', 'date_of_birth', 'gender',
                'student_email', 'student_phone', 'guardian_given_name',
                'guardian_family_name', 'guardian_email', 'guardian_phone',
                'household_name', 'primary_language',
            ];
            $changes = $this->input('changes', []);
            if (is_array($changes) && array_diff(array_keys($changes), $allowed) !== []) {
                $validator->errors()->add('changes', 'One or more profile fields are not correctable.');
            }

            $guardianFields = array_filter(array_keys(is_array($changes) ? $changes : []), fn (string $key): bool => str_starts_with($key, 'guardian_'));
            if ($guardianFields !== [] && ! $this->filled('guardian_id')) {
                $validator->errors()->add('guardian_id', 'Guardian profile changes require an explicit guardian.');
            }
            $householdFields = array_intersect(array_keys(is_array($changes) ? $changes : []), ['household_name', 'primary_language']);
            if ($householdFields !== [] && ! $this->filled('expected_household_version')) {
                $validator->errors()->add('expected_household_version', 'Household changes require the current household version.');
            }
        }];
    }
}
