<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class QueueMobileBackgroundJobRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('mobile.background-jobs.create') ?? false;
    }

    public function rules(): array
    {
        return [
            'job_key' => ['required', 'string', 'min:16', 'max:180'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:180'],
            'task_type' => ['required', Rule::in(['mobile.sync', 'media.finalize', 'push.receipts.pull'])],
            'payload_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'network_constraint' => ['required', Rule::in(['connected', 'unmetered'])],
            'scheduled_at' => ['required', 'date'],
            'expires_at' => ['required', 'date', 'after:scheduled_at'],
        ];
    }
}
