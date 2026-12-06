<?php

namespace App\Domain\Communication\Models;

use App\Domain\Shared\Models\TenantModel;

final class CommunicationMessageTemplate extends TenantModel
{
    protected $hidden = ['body_encrypted'];

    protected function casts(): array
    {
        return ['body_encrypted' => 'encrypted', 'published_at' => 'immutable_datetime'];
    }
}
