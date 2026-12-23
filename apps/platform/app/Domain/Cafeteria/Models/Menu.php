<?php

namespace App\Domain\Cafeteria\Models;

use App\Domain\Shared\Models\TenantModel;

final class Menu extends TenantModel
{
    protected $table = 'cafeteria_menus';

    protected $hidden = [
        'request_checksum',
        'request_key',
        'created_by',
    ];
}
