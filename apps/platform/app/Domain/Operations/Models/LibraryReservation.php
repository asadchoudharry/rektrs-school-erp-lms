<?php

namespace App\Domain\Operations\Models;

use App\Domain\Shared\Models\TenantModel;

final class LibraryReservation extends TenantModel
{
    protected function casts(): array
    {
        return [
            'reserved_at' => 'immutable_datetime',
            'ready_until' => 'immutable_datetime',
            'fulfilled_at' => 'immutable_datetime',
        ];
    }
}
