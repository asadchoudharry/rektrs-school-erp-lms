<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class RecordMobileSyncCheckpointRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('mobile.sync.pull') ?? false;
    }

    public function rules(): array
    {
        return [
            'checkpoint_key' => ['required', 'string', 'min:16', 'max:180'],
            'from_server_sequence' => ['required', 'integer', 'min:0'],
            'to_server_sequence' => ['required', 'integer', 'gte:from_server_sequence'],
            'collections' => ['required', 'array', 'min:1', 'max:12'],
            'collections.*' => ['required', 'string', 'max:80'],
            'change_count' => ['required', 'integer', 'between:0,500'],
            'response_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ];
    }
}
