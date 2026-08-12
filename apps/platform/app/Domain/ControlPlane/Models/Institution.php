<?php

namespace App\Domain\ControlPlane\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Institution extends ControlPlaneModel
{
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function campuses(): HasMany
    {
        return $this->hasMany(Campus::class);
    }
}

