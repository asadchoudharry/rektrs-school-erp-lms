<?php

namespace App\Domain\Sis\Models;

use App\Domain\Shared\Models\TenantModel;

final class StudentDuplicateCase extends TenantModel
{
    protected $table = 'sis_duplicate_student_cases';

    protected function casts(): array
    {
        return [
            'matching_signals' => 'array',
            'reason_ciphertext' => 'encrypted',
            'decision_reason_ciphertext' => 'encrypted',
            'requested_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
        ];
    }
}
