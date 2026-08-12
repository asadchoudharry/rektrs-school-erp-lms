<?php

namespace App\Domain\Identity\Models;

use App\Domain\Shared\Models\TenantModel;

final class TenantRoleAssignmentEvent extends TenantModel
{
    protected function casts(): array
    {
        return ['assigned_at' => 'immutable_datetime'];
    }
}
