<?php

namespace App\Domain\Operations\Models;

use App\Domain\Shared\Models\TenantModel;

final class FixedAsset extends TenantModel
{
    protected function casts(): array
    {
        return ['acquired_on' => 'immutable_date'];
    }
}
