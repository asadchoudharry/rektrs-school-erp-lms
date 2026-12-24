<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class RequestStudentHouseholdTransferRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'source_household_id' => ['required', 'uuid'],
            'target_household_id' => ['required', 'uuid', 'different:source_household_id'],
            'target_primary_guardian_id' => ['required', 'uuid'],
            'expected_student_version' => ['required', 'integer', 'min:1'],
            'expected_source_household_version' => ['required', 'integer', 'min:1'],
            'expected_target_household_version' => ['required', 'integer', 'min:1'],
            'target_relationship' => ['required', 'string', 'min:2', 'max:60'],
            'target_financial_responsibility' => ['required', 'boolean'],
            'target_can_pick_up' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'student_id' => ['prohibited'],
            'status' => ['prohibited'],
            'requested_by' => ['prohibited'],
        ];
    }
}
