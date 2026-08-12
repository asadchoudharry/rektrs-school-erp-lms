<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class AllocateHostelBedRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('operations.hostel.allocate') ?? false;
    }

    public function rules(): array
    {
        return [
            'student_id' => ['required', 'uuid'],
            'allocation_key' => ['required', 'string', 'min:16', 'max:180'],
            'bed_code' => ['required', 'string', 'max:32'],
            'guardian_evidence_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'check_in_at' => ['required', 'date'],
        ];
    }
}
