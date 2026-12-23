<?php

namespace App\Domain\Intelligence\Models;

use App\Domain\Shared\Models\TenantModel;

final class AiProviderCredential extends TenantModel
{
    protected $hidden = ['encrypted_credentials', 'credential_fingerprint'];

    protected function casts(): array
    {
        return ['encrypted_credentials' => 'encrypted:array'];
    }
}
