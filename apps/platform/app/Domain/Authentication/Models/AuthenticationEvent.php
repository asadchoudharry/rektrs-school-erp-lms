<?php

namespace App\Domain\Authentication\Models;

use App\Domain\ControlPlane\Models\ControlPlaneModel;

final class AuthenticationEvent extends ControlPlaneModel
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
