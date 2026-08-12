<?php

namespace App\Domain\Operations\Models;

use App\Domain\Shared\Models\TenantModel;

final class TransportRoute extends TenantModel
{
    protected function casts(): array
    {
        return ['stops' => 'array'];
    }
}
