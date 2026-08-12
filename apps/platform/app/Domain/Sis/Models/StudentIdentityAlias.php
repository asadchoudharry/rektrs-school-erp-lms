<?php

namespace App\Domain\Sis\Models;

use App\Domain\Shared\Models\TenantModel;

final class StudentIdentityAlias extends TenantModel
{
    protected function casts(): array
    {
        return ['resolved_at' => 'immutable_datetime'];
    }
}
