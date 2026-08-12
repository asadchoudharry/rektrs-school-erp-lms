<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class RecordTransportLocationEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('operations.transport.location.record') ?? false;
    }

    public function rules(): array
    {
        return [
            'transport_route_id' => ['nullable', 'uuid'],
            'event_key' => ['required', 'string', 'min:16', 'max:180'],
            'provider' => ['required', 'string', 'max:48'],
            'device_reference_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'position_geohash' => ['required', 'regex:/^[0-9b-hjkmnp-z]{5,12}$/'],
            'precision_meters' => ['required', 'integer', 'between:10,5000'],
            'speed_kph' => ['nullable', 'integer', 'between:0,180'],
            'payload_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'occurred_at' => ['required', 'date'],
            'retention_expires_at' => ['required', 'date', 'after:occurred_at'],
        ];
    }
}
