<?php

namespace App\Domain\Onboarding\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FreshSchoolDatabase
{
    /** @return array<string, mixed> */
    public static function evidence(string $tenantId): array
    {
        // Forced RLS returns no rows for a different/unset scope. Those zeroes
        // are not proof that the requested school is empty.
        $scope = DB::selectOne("SELECT current_setting('app.tenant_id', true) AS tenant_id");
        if (($scope->tenant_id ?? null) !== $tenantId
            || ! DB::table('tenants')->where('id', $tenantId)->exists()) {
            throw ValidationException::withMessages([
                'fresh_database' => 'Empty-school evidence requires the exact existing tenant database scope.',
            ]);
        }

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
