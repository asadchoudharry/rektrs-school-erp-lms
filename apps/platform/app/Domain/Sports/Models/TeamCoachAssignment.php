<?php

namespace App\Domain\Sports\Models;

use App\Domain\Shared\Models\TenantModel;

final class TeamCoachAssignment extends TenantModel
{
    protected $hidden = ['tenant_id', 'institution_id', 'request_key', 'request_checksum'];
}
