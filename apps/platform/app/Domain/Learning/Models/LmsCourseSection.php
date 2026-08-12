<?php

namespace App\Domain\Learning\Models;

use App\Domain\Shared\Models\TenantModel;

final class LmsCourseSection extends TenantModel
{
    protected function casts(): array
    {
        return ['release_at' => 'immutable_datetime'];
    }
}
