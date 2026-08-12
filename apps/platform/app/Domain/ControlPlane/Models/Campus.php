<?php

namespace App\Domain\ControlPlane\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Campus extends ControlPlaneModel
{
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }
}

