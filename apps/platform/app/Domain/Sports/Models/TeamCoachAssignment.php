<?php

namespace App\Domain\Sports\Models;

use App\Domain\Shared\Models\TenantModel;
use Illuminate\Database\Eloquent\SoftDeletes;

final class TeamCoachAssignment extends TenantModel
{
    use SoftDeletes;

    protected $hidden = ['tenant_id', 'institution_id', 'request_key', 'request_checksum', 'delete_request_key', 'delete_request_checksum', 'deleted_at'];
}
