<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AcknowledgeResultPublicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('exams.results.acknowledge') ?? false;
    }

    public function rules(): array
    {
        return [
            'recipient_type' => ['required', Rule::in(['student', 'guardian'])],
            'recipient_id' => ['required', 'uuid'],
            'channel' => [
                'sometimes',
                Rule::in(['portal', 'mobile_push', 'email', 'sms', 'whatsapp']),
            ],
        ];
    }
}
