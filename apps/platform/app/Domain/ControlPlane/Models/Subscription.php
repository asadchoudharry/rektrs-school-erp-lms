<?php

namespace App\Domain\ControlPlane\Models;

final class Subscription extends ControlPlaneModel
{
    protected function casts(): array
    {
        return [
            'trial_ends_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
        ];
    }
}

