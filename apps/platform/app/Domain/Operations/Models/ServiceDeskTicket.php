<?php

namespace App\Domain\Operations\Models;

use App\Domain\Shared\Models\TenantModel;

final class ServiceDeskTicket extends TenantModel
{
    protected function casts(): array
    {
        return [
            'due_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
            'retention_expires_at' => 'immutable_datetime',
        ];
    }
}
