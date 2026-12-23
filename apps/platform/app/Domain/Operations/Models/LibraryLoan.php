<?php

namespace App\Domain\Operations\Models;

use App\Domain\Shared\Models\TenantModel;

/**
 * @property array<string, mixed>|null $circulation_rule_snapshot
 */
final class LibraryLoan extends TenantModel
{
    protected function casts(): array
    {
        return [
            'circulation_rule_snapshot' => 'array',
            'issued_at' => 'immutable_datetime',
            'due_at' => 'immutable_datetime',
            'returned_at' => 'immutable_datetime',
        ];
    }
}
