<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class RecordSisMigrationRehearsalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('sis.migrations.rehearse') ?? false;
    }

    public function rules(): array
    {
        return [
            'source_name' => ['required', 'string', 'max:180'],
            'source_fingerprint' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]+$/'],
            'sanitized_at' => ['required', 'date'],
            'contains_direct_identifiers' => ['required', 'boolean', 'declined'],
            'expected_counts' => ['required', 'array'],
            'observed_counts' => ['required', 'array'],
            'checks' => ['required', 'array', 'min:1'],
            'checks.*.name' => ['required', 'string', 'max:120'],
            'checks.*.status' => ['required', 'in:passed,review,blocked'],
            'checks.*.source_count' => ['nullable', 'integer', 'min:0'],
            'checks.*.target_count' => ['nullable', 'integer', 'min:0'],
            'checks.*.difference' => ['nullable', 'integer'],
            'checks.*.details' => ['nullable', 'array'],
            'review_items' => ['present', 'array'],
            'review_items.*.severity' => ['required', 'in:warning,blocking'],
            'review_items.*.issue_type' => ['required', 'string', 'max:100'],
            'review_items.*.source_table' => ['required', 'string', 'max:80'],
            'review_items.*.source_id' => ['nullable', 'string', 'max:120'],
            'review_items.*.payload' => ['nullable', 'array'],
        ];
    }
}
