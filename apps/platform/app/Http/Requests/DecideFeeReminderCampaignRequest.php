<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class DecideFeeReminderCampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('finance.reminders.approve') ?? false;
    }

    public function rules(): array
    {
        return ['decision' => ['required', Rule::in(['approved', 'rejected'])]];
    }
}
