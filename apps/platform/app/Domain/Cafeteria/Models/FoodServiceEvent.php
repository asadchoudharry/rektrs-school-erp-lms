<?php

namespace App\Domain\Cafeteria\Models;

use App\Domain\Shared\Models\TenantModel;

final class FoodServiceEvent extends TenantModel
{
    protected $table = 'cafeteria_food_service_events';

    protected $hidden = ['event_key_hash', 'request_fingerprint'];

    protected function casts(): array
    {
        return ['served_at' => 'immutable_datetime'];
    }
}
