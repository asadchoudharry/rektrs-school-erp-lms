<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class CreateRecruitmentApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('operations.recruitment.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'application_key' => ['required', 'string', 'min:16', 'max:180'],
            'candidate_reference_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'vacancy_code' => ['required', 'string', 'max:80'],
            'document_bundle_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ];
    }
}
