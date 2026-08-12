<?php

namespace App\Domain\Learning\Models;

use App\Domain\Shared\Models\TenantModel;

final class LmsLtiToolRegistration extends TenantModel
{
    protected function casts(): array
    {
        return ['scopes' => 'array', 'verified_at' => 'immutable_datetime'];
    }
}
