<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class TransitionExamResultsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'audience' => [
                'sometimes',
                Rule::in(['students', 'guardians', 'students_and_guardians', 'staff']),
            ],
            'scheduled_for' => ['nullable', 'date', 'after:now'],
            'delivery_channels' => ['sometimes', 'array', 'min:1'],
            'delivery_channels.*' => [
                Rule::in(['portal', 'mobile_push', 'email', 'sms', 'whatsapp']),
            ],
        ];
    }
}
