<?php

namespace App\Domain\Operations\Models;

use App\Domain\Shared\Models\TenantModel;

final class HostelVisitor extends TenantModel
{
    protected $hidden = ['visit_key', 'request_checksum', 'visitor_name', 'contact_number', 'purpose'];

    protected function casts(): array
    {
        return [
            'visitor_name' => 'encrypted',
            'contact_number' => 'encrypted',
            'purpose' => 'encrypted',
            'expected_at' => 'immutable_datetime',
            'checked_in_at' => 'immutable_datetime',
            'checked_out_at' => 'immutable_datetime',
            'retention_expires_at' => 'immutable_datetime',
        ];
    }
}
