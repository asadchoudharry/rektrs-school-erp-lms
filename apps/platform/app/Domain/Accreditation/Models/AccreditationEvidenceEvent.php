<?php

namespace App\Domain\Accreditation\Models;

use App\Domain\Shared\Models\TenantModel;
use Carbon\CarbonImmutable;

/** @property-read CarbonImmutable $occurred_at */
final class AccreditationEvidenceEvent extends TenantModel
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
