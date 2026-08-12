<?php

namespace App\Domain\ControlPlane\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Tenant extends ControlPlaneModel
{
    protected function casts(): array
    {
        return [
            'trial_ends_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function institutions(): HasMany
    {
        return $this->hasMany(Institution::class);
    }
}

