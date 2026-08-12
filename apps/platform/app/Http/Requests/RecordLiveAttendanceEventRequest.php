<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RecordLiveAttendanceEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('live_classes.attendance.ingest') ?? false;
    }

    public function rules(): array
    {
        return [
            'student_id' => ['nullable', 'uuid'],
            'event_key' => ['required', 'string', 'min:16', 'max:160'],
            'participant_reference_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'event_type' => ['required', Rule::in(['joined', 'left', 'heartbeat'])],
            'source' => ['required', Rule::in(['zoom', 'google_meet', 'bigbluebutton', 'manual_review'])],
            'payload_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'occurred_at' => ['required', 'date', 'before_or_equal:now'],
        ];
    }
}
