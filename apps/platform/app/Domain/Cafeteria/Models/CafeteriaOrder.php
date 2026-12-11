<?php

namespace App\Domain\Cafeteria\Models;

use App\Domain\Shared\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class CafeteriaOrder extends TenantModel
{
    protected $table = 'cafeteria_orders';

    protected $hidden = ['request_key_hash', 'request_fingerprint', 'created_by'];

    public function lines(): HasMany
    {
        return $this->hasMany(CafeteriaOrderLine::class, 'cafeteria_order_id');
    }

    public function serviceEvents(): HasMany
    {
        return $this->hasMany(FoodServiceEvent::class, 'cafeteria_order_id');
    }
}
