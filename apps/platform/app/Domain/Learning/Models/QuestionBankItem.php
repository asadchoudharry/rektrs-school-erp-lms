<?php

namespace App\Domain\Learning\Models;

use App\Domain\Shared\Models\TenantModel;

final class QuestionBankItem extends TenantModel
{
    protected $hidden = ['tenant_id', 'institution_id', 'request_key', 'request_checksum', 'correct_index'];

    protected function casts(): array
    {
        return ['options' => 'array'];
    }
}
