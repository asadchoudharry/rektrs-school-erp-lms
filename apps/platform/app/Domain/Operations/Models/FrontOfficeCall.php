<?php

namespace App\Domain\Operations\Models;

use App\Domain\Shared\Models\TenantModel;

final class FrontOfficeCall extends TenantModel
{
    protected $hidden = ['call_key', 'request_checksum'];

    protected function casts(): array
    {
        return [
            'contact_name' => 'encrypted',
            'phone_number' => 'encrypted',
            'notes' => 'encrypted',
            'called_at' => 'immutable_datetime',
            'duration_seconds' => 'integer',
        ];
    }
}
