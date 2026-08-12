<?php

namespace App\Domain\Sis\Models;

use App\Domain\Shared\Models\TenantModel;

final class LegacyRecordLink extends TenantModel
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['metadata' => 'array'];
    }
}
