<?php

namespace App\Domain\ControlPlane\Models;

final class AuditEvent extends ControlPlaneModel
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'before' => 'array',
            'after' => 'array',
            'metadata' => 'array',
            'occurred_at' => 'immutable_datetime',
        ];
    }
}

