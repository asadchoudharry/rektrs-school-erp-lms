<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class DecideExtensionInstallationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('extensions.installations.approve') ?? false;
    }

    public function rules(): array
    {
        return ['decision' => ['required', Rule::in(['active', 'rejected'])]];
    }
}
