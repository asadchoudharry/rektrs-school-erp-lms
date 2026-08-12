<?php

namespace App\Domain\Sis\Models;

use App\Domain\Shared\Models\TenantModel;

final class StudentHouseholdTransferRequest extends TenantModel
{
    protected $table = 'sis_household_transfer_requests';

    protected function casts(): array
    {
        return [
            'reason_ciphertext' => 'encrypted',
            'decision_reason_ciphertext' => 'encrypted',
            'target_financial_responsibility' => 'boolean',
            'target_can_pick_up' => 'boolean',
            'requested_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
        ];
    }
}
