<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ScheduleLiveClassRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('live_classes.sessions.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'live_provider_profile_id' => ['required', 'uuid'],
            'lms_course_id' => ['nullable', 'uuid', 'required_without:academic_section_id'],
            'academic_section_id' => ['nullable', 'uuid', 'required_without:lms_course_id'],
            'external_event_key' => ['required', 'string', 'min:16', 'max:160'],
            'provider' => ['required', Rule::in(['zoom', 'google_meet', 'bigbluebutton'])],
            'title' => ['required', 'string', 'max:180'],
            'timezone' => ['required', 'timezone:all'],
            'starts_at' => ['required', 'date', 'after:now'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'join_policy' => ['required', Rule::in(['enrolled_only', 'section_only', 'invited_only', 'staff_only'])],
            'recording_policy' => ['required', Rule::in(['disabled', 'teacher_only', 'enrolled_until_expiry'])],
        ];
    }
}
