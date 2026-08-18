<?php

namespace App\Domain\Sis\Models;

use App\Domain\Shared\Models\TenantModel;

/**
 * @property string $request_fingerprint
 * @property string $transition
 * @property string $institution_id
 * @property string $student_id
 */
final class StudentLifecycleOperationReceipt extends TenantModel
{
    protected $table = 'sis_student_lifecycle_operation_receipts';

    protected function casts(): array
    {
        return [
            'performed_at' => 'immutable_datetime',
        ];
    }
}
