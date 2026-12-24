<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RequestStudentDuplicateReviewRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'canonical_student_id' => ['required', 'uuid', 'different:duplicate_student_id'],
            'duplicate_student_id' => ['required', 'uuid', 'different:canonical_student_id'],
            'expected_canonical_version' => ['required', 'integer', 'min:1'],
            'expected_duplicate_version' => ['required', 'integer', 'min:1'],
            'matching_signals' => ['required', 'array', 'min:2', 'max:5'],
            'matching_signals.*' => ['required', 'distinct', Rule::in([
                'same_name', 'same_date_of_birth', 'same_guardian_contact', 'same_legacy_identity', 'manual_document_match',
            ])],
            'confidence_basis_points' => ['required', 'integer', 'min:5000', 'max:10000'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'status' => ['prohibited'],
            'requested_by' => ['prohibited'],
        ];
    }
}
