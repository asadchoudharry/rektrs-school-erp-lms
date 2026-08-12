<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RegisterServiceDeskTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('operations.service_desk.tickets.create') ?? false;
    }

    public function rules(): array
    {
        return [
            'ticket_key' => ['required', 'string', 'min:16', 'max:180'],
            'requester_reference_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'category' => ['required', Rule::in(['it', 'facilities', 'transport', 'hostel', 'library', 'general'])],
            'priority' => ['required', Rule::in(['low', 'normal', 'high', 'critical'])],
            'summary_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'assigned_to' => ['nullable', 'uuid'],
            'due_at' => ['nullable', 'date'],
            'retention_expires_at' => ['required', 'date', 'after:now'],
        ];
    }
}
