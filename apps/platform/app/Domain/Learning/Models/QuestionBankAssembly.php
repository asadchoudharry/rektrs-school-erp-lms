<?php

namespace App\Domain\Learning\Models;

use App\Domain\Shared\Models\TenantModel;

final class QuestionBankAssembly extends TenantModel
{
    protected $hidden = ['tenant_id', 'institution_id', 'request_key', 'request_checksum'];

    protected function casts(): array
    {
        return ['item_ids' => 'array'];
    }
}
