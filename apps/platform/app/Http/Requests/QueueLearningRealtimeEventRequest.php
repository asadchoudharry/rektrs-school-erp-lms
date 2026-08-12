<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class QueueLearningRealtimeEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('lms.realtime.publish') ?? false;
    }

    public function rules(): array
    {
        return [
            'event_key' => ['required', 'string', 'min:16', 'max:180'],
            'channel_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'event_type' => ['required', Rule::in([
                'course_published',
                'assignment_graded',
                'live_class_started',
                'discussion_updated',
                'certificate_issued',
            ])],
            'payload_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'audience_policy' => ['required', Rule::in([
                'course_enrollment',
                'academic_section',
                'named_staff',
            ])],
        ];
    }
}
