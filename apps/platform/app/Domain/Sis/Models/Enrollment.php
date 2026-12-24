<?php

namespace App\Domain\Sis\Models;

use App\Domain\Academics\Models\AcademicSection;
use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Shared\Models\TenantModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property CarbonImmutable|null $started_on
 * @property CarbonImmutable|null $ended_on
 * @property int $version
 */
final class Enrollment extends TenantModel
{
    protected function casts(): array
    {
        return [
            'started_on' => 'immutable_date',
            'ended_on' => 'immutable_date',
            'version' => 'integer',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<AcademicSession, $this> */
    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    /** @return BelongsTo<AcademicSection, $this> */
    public function academicSection(): BelongsTo
    {
        return $this->belongsTo(AcademicSection::class);
    }
}
