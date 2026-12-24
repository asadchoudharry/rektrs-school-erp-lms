<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ReviewAccreditationEvidenceRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
    }

    public function authorize(): bool
    {
        return $this->user()?->can('accreditation.evidence.review') ?? false;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'string', 'min:16', 'max:180'],
            'decision' => ['required', Rule::in(['accepted', 'revision_required', 'rejected'])],
            'comment' => ['required_if:decision,revision_required,rejected', 'nullable', 'string', 'max:2000'],
        ];
    }
}
