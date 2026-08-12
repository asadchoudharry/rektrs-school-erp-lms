<?php

namespace App\Domain\Operations\Models;

use App\Domain\Shared\Models\TenantModel;

final class RecruitmentApplication extends TenantModel
{
    protected function casts(): array
    {
        return ['decided_at' => 'immutable_datetime'];
    }
}
