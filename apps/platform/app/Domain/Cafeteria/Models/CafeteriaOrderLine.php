<?php

namespace App\Domain\Cafeteria\Models;

use App\Domain\Shared\Models\TenantModel;

final class CafeteriaOrderLine extends TenantModel
{
    protected $table = 'cafeteria_order_lines';

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'unit_price_minor' => 'integer', 'line_total_minor' => 'integer'];
    }
}
