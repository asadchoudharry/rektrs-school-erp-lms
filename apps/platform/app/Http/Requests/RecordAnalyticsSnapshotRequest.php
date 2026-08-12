<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class RecordAnalyticsSnapshotRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('analytics.snapshots.record') ?? false;
    }

    public function rules(): array
    {
        return [
            'snapshot_key' => ['required', 'string', 'min:16', 'max:180'],
            'window_starts_at' => ['required', 'date'],
            'window_ends_at' => ['required', 'date', 'after:window_starts_at'],
            'slice_reference_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'numerator' => ['required', 'integer', 'min:0'],
            'denominator' => ['required', 'integer', 'min:1'],
            'value_basis_points' => ['required', 'integer', 'between:0,10000'],
            'cohort_size' => ['required', 'integer', 'min:1'],
            'input_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ];
    }
}
