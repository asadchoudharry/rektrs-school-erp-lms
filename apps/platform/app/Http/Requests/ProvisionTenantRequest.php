<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ProvisionTenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('platform.tenants.create') ?? false;
    }

    public function rules(): array
    {
        return [
            'legal_name' => ['required', 'string', 'max:180'],
            'slug' => [
                'required',
                'string',
                'max:80',
                'regex:/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/',
            ],
            'plan_code' => ['required', 'string', Rule::exists('plans', 'code')],
            'data_region' => ['required', 'string', 'max:32'],
            'currency' => ['required', 'string', 'size:3'],
            'locale' => ['required', 'string', 'max:12'],
            'timezone' => ['required', 'timezone:all'],
            'institution_name' => ['required', 'string', 'max:180'],
            'campus_name' => ['required', 'string', 'max:180'],
            'campus_code' => ['required', 'string', 'max:30'],
            'owner_email' => ['required', 'email:rfc', 'max:254'],
        ];
    }
}
