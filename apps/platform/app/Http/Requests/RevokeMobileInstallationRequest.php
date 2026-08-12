<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class RevokeMobileInstallationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('mobile.devices.revoke') ?? false;
    }

    public function rules(): array
    {
        return [];
    }
}
