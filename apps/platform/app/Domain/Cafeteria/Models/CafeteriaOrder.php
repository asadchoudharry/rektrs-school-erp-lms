<?php

namespace App\Domain\Cafeteria\Models;

use App\Domain\Shared\Models\TenantModel;
use App\Domain\Sis\Models\Student;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class CafeteriaOrder extends TenantModel
{
    protected $table = 'cafeteria_orders';

    protected $hidden = ['request_key_hash', 'request_fingerprint', 'created_by'];

    /** @return HasMany<CafeteriaOrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(CafeteriaOrderLine::class, 'cafeteria_order_id');
    }

    /** @return HasMany<FoodServiceEvent, $this> */
    public function serviceEvents(): HasMany
    {
        return $this->hasMany(FoodServiceEvent::class, 'cafeteria_order_id');
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
