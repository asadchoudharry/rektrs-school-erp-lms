<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CreateLmsCourseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('lms.courses.create') ?? false;
    }

    public function rules(): array
    {
        return [
            'subject_offering_id' => ['nullable', 'uuid'],
            'code' => ['required', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:180'],
            'summary' => ['nullable', 'string', 'max:4000'],
            'version' => ['sometimes', 'integer', 'min:1'],
            'completion_policy' => ['sometimes', 'array'],
            'standards' => ['sometimes', 'array'],
            'standards.*' => ['string', 'max:120'],
            'sections' => ['required', 'array', 'min:1', 'max:80'],
            'sections.*.title' => ['required', 'string', 'max:180'],
            'sections.*.release_at' => ['nullable', 'date'],
            'sections.*.items' => ['required', 'array', 'min:1', 'max:250'],
            'sections.*.items.*.kind' => [
                'required',
                Rule::in(['video', 'audio', 'document', 'link', 'scorm', 'xapi', 'lti', 'text', 'interactive']),
            ],
            'sections.*.items.*.title' => ['required', 'string', 'max:180'],
            'sections.*.items.*.content_reference' => ['nullable', 'string', 'max:500'],
            'sections.*.items.*.content_checksum' => ['nullable', 'regex:/^[a-f0-9]{64}$/'],
            'sections.*.items.*.retention_class' => ['sometimes', 'string', 'max:48'],
            'sections.*.items.*.required' => ['sometimes', 'boolean'],
            'sections.*.items.*.release_at' => ['nullable', 'date'],
            'sections.*.items.*.metadata' => ['sometimes', 'array'],
        ];
    }
}
