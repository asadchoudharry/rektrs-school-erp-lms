<?php

namespace App\Domain\Cafeteria\Models;

use App\Domain\Shared\Models\TenantModel;

final class MenuItem extends TenantModel
{
    protected $table = 'cafeteria_menu_items';

    protected $hidden = [
        'request_checksum',
        'request_key',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'price_minor' => 'integer',
        ];
    }
}
