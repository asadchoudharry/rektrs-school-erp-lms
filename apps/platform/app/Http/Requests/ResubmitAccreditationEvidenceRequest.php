<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ResubmitAccreditationEvidenceRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
    }

    public function authorize(): bool
    {
        return $this->user()?->can('accreditation.evidence.submit') ?? false;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'string', 'min:16', 'max:180'],
            'document_artifact_id' => ['required', 'uuid'],
        ];
    }
}
