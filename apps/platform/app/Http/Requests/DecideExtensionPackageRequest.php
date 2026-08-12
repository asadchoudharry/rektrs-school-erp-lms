<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class DecideExtensionPackageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('extensions.packages.verify') ?? false;
    }

    public function rules(): array
    {
        return ['decision' => ['required', Rule::in(['verified', 'rejected'])]];
    }
}
