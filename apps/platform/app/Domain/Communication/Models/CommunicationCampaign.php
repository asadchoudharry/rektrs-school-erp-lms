<?php

namespace App\Domain\Communication\Models;

use App\Domain\Shared\Models\TenantModel;

final class CommunicationCampaign extends TenantModel
{
    protected function casts(): array
    {
        return [
            'channels' => 'array',
            'audience_filters' => 'array',
            'approved_at' => 'immutable_datetime',
            'scheduled_for' => 'immutable_datetime',
        ];
    }
}
