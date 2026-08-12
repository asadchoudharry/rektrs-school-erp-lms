<?php

namespace App\Domain\Release\Models;

use App\Domain\Shared\Models\TenantModel;

final class ReleaseUatSignoff extends TenantModel
{
    protected function casts(): array
    {
        return ['signed_at' => 'immutable_datetime'];
    }
}
