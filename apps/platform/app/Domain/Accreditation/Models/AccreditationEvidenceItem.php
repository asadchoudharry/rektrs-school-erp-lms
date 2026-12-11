<?php

namespace App\Domain\Accreditation\Models;

use App\Domain\Shared\Models\TenantModel;

final class AccreditationEvidenceItem extends TenantModel
{
    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'submitted_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
        ];
    }
}
