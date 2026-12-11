<?php

namespace App\Domain\Identity\Models;

use App\Domain\Shared\Models\TenantModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class TenantMembership extends TenantModel
{
    protected function casts(): array
    {
        return [
            'permissions' => 'array',
            'invited_at' => 'immutable_datetime',
            'accepted_at' => 'immutable_datetime',
            'mfa_required_at' => 'immutable_datetime',
            'mfa_verified_at' => 'immutable_datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
