<?php

namespace App\Domain\Finance\Models;

use App\Domain\Shared\Models\TenantModel;

final class FeeReminderCampaign extends TenantModel
{
    protected function casts(): array
    {
        return [
            'audience_filters' => 'array',
            'approved_at' => 'immutable_datetime',
            'scheduled_for' => 'immutable_datetime',
        ];
    }
}
