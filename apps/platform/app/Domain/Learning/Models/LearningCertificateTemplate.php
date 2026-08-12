<?php

namespace App\Domain\Learning\Models;

use App\Domain\Shared\Models\TenantModel;

final class LearningCertificateTemplate extends TenantModel
{
    protected function casts(): array
    {
        return [
            'completion_policy' => 'array',
            'published_at' => 'immutable_datetime',
        ];
    }
}
