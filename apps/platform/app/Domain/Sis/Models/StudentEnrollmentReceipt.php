<?php

namespace App\Domain\Sis\Models;

use App\Domain\Shared\Models\TenantModel;

/**
 * @property string $request_fingerprint
 * @property string $institution_id
 * @property string $campus_id
 * @property string $academic_session_id
 * @property string $student_id
 */
final class StudentEnrollmentReceipt extends TenantModel
{
    protected $table = 'sis_student_enrollment_receipts';

    protected function casts(): array
    {
        return [
            'enrolled_at' => 'immutable_datetime',
        ];
    }
}
