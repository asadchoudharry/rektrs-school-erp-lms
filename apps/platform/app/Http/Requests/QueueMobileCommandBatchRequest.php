<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class QueueMobileCommandBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('mobile.sync.commands') ?? false;
    }

    public function rules(): array
    {
        return [
            'commands' => ['required', 'array', 'min:1', 'max:100'],
            'commands.*.command_key' => ['required', 'string', 'min:16', 'max:180'],
            'commands.*.idempotency_key' => ['required', 'string', 'min:16', 'max:180', 'distinct'],
            'commands.*.command_type' => ['required', 'string', 'max:100'],
            'commands.*.aggregate_reference_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'commands.*.expected_version' => ['nullable', 'integer', 'min:0'],
            'commands.*.payload_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'commands.*.occurred_at' => ['required', 'date'],
        ];
    }
}
