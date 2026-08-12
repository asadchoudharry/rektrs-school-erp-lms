<?php

namespace App\Domain\ControlPlane\Models;

final class Plan extends ControlPlaneModel
{
    protected function casts(): array
    {
        return [
            'billing_intervals' => 'array',
            'features' => 'array',
            'limits' => 'array',
            'is_active' => 'boolean',
        ];
    }
}

