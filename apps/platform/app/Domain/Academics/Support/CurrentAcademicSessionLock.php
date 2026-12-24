<?php

namespace App\Domain\Academics\Support;

use Illuminate\Support\Facades\DB;

final class CurrentAcademicSessionLock
{
    public function acquire(string $tenantId, string $campusId): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::select(
            'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
            ['academic-current-session:'.$tenantId.':'.$campusId],
        );
    }
}
