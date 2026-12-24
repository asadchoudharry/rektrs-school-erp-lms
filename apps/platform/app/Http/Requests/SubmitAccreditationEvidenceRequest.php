<?php

namespace App\Http\Requests;

use App\Domain\Accreditation\Support\AccreditationCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SubmitAccreditationEvidenceRequest extends FormRequest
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
            'framework_code' => ['required', 'string', Rule::in(AccreditationCatalog::frameworkCodes())],
            'standard_code' => ['required', 'string', Rule::in(AccreditationCatalog::standardCodes())],
            'title' => ['required', 'string', 'max:180'],
            'summary' => ['nullable', 'string', 'max:2000'],
            'document_artifact_id' => ['required', 'uuid'],
        ];
    }
}
