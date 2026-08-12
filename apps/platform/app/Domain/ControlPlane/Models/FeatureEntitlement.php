<?php

namespace App\Domain\ControlPlane\Models;

final class FeatureEntitlement extends ControlPlaneModel
{
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'limits' => 'array',
            'metadata' => 'array',
        ];
    }
}

