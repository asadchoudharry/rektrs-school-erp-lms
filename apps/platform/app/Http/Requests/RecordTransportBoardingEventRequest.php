<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RecordTransportBoardingEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('operations.transport.events.record') ?? false;
    }

    public function rules(): array
    {
        return [
            'event_key' => ['required', 'string', 'min:16', 'max:180'],
            'event_type' => ['required', Rule::in(['boarded', 'alighted', 'missed', 'manual_override'])],
            'source' => ['required', Rule::in(['qr', 'rfid', 'nfc', 'gps', 'manual_review'])],
            'stop_code' => ['required', 'string', 'max:80'],
            'device_reference_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'payload_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'occurred_at' => ['required', 'date'],
        ];
    }
}
