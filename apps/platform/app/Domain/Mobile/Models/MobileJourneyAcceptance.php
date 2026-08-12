<?php

namespace App\Domain\Mobile\Models;

use App\Domain\Shared\Models\TenantModel;

final class MobileJourneyAcceptance extends TenantModel
{
    protected function casts(): array
    {
        return [
            'locales' => 'array',
        ];
    }
}
