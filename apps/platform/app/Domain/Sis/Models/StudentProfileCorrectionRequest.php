<?php

namespace App\Domain\Sis\Models;

use App\Domain\Shared\Models\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property \Carbon\CarbonImmutable|null $requested_at
 * @property \Carbon\CarbonImmutable|null $decided_at
 */
final class StudentProfileCorrectionRequest extends TenantModel
{
    protected $table = 'sis_profile_correction_requests';

    protected function casts(): array
    {
        return [
            'change_keys' => 'array',
            'changes_ciphertext' => 'encrypted:array',
            'requested_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<Guardian, $this> */
    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }

    /** @return BelongsTo<Household, $this> */
    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }
}
