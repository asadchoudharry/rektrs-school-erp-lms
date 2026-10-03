<?php

namespace App\Domain\Onboarding\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FreshSchoolDatabase
{
    /** @return array<string, mixed> */
    public static function evidence(string $tenantId): array
    {
        $counts = [];
        foreach (['households', 'guardians', 'students', 'student_guardians', 'enrollments',
            'legacy_record_links', 'tenant_import_plans', 'tenant_import_batches'] as $table) {
            $counts[$table] = DB::table($table)->where('tenant_id', $tenantId)->count();
        }
        if (array_sum($counts) !== 0) {
            throw ValidationException::withMessages([
                'fresh_database' => 'Fresh school setup requires empty learner, family, enrollment and legacy import records.',
            ]);
        }

        return ['data_setup_mode' => 'fresh_start', 'tenant_id' => $tenantId,
            'record_counts' => $counts, 'legacy_import_enabled' => false];
    }

    public static function rejectLegacyImport(string $tenantId): void
    {
        if (DB::table('tenant_onboarding_runs')->where('tenant_id', $tenantId)
            ->where('data_setup_mode', 'fresh_start')->exists()) {
            throw ValidationException::withMessages([
                'source_system' => 'Legacy student and related data imports are disabled for this fresh SaaS school.',
            ]);
        }
    }
}
