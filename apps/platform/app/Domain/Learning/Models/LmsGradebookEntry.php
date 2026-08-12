<?php

namespace App\Domain\Learning\Models;

use App\Domain\Shared\Models\TenantModel;

final class LmsGradebookEntry extends TenantModel
{
    protected function casts(): array
    {
        return ['published_at' => 'immutable_datetime'];
    }
}
