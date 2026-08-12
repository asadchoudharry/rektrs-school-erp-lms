<?php

namespace App\Domain\Learning\Models;

use App\Domain\Shared\Models\TenantModel;

final class LmsSubmission extends TenantModel
{
    protected function casts(): array
    {
        return [
            'submitted_at' => 'immutable_datetime',
            'graded_at' => 'immutable_datetime',
        ];
    }
}
