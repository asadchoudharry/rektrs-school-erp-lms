<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('households', 'institution_id')) {
            Schema::table('households', function (Blueprint $table): void {
                $table->uuid('institution_id')->nullable()->after('tenant_id');
                $table->index(['tenant_id', 'institution_id'], 'households_tenant_institution_idx');
                $table->foreign('institution_id', 'households_institution_fk')
                    ->references('id')->on('institutions')->restrictOnDelete();
            });
        }

        foreach (DB::table('tenants')->orderBy('id')->pluck('id') as $tenantId) {
            DB::select('SELECT set_config(?, ?, true)', ['app.tenant_id', (string) $tenantId]);
            DB::statement(<<<'SQL'
                WITH household_institutions AS (
                    SELECT tenant_id, household_id, MIN(institution_id::text)::uuid AS institution_id
                    FROM (
                        SELECT tenant_id, household_id, institution_id
                        FROM students
                        WHERE household_id IS NOT NULL AND institution_id IS NOT NULL

                        UNION ALL

                        SELECT tenant_id, household_id, institution_id
                        FROM family_accounts
                        WHERE household_id IS NOT NULL AND institution_id IS NOT NULL

                        UNION ALL

                        SELECT tenant_id, household_id, institution_id
                        FROM admission_applications
                        WHERE household_id IS NOT NULL AND institution_id IS NOT NULL
                    ) refs
                    GROUP BY tenant_id, household_id
                    HAVING COUNT(DISTINCT institution_id) = 1
                )
                UPDATE households
                SET institution_id = household_institutions.institution_id
                FROM household_institutions
                WHERE households.tenant_id = household_institutions.tenant_id
                  AND households.id = household_institutions.household_id
                  AND households.institution_id IS NULL
            SQL);
        }

        DB::select('SELECT set_config(?, ?, true)', ['app.tenant_id', '']);
    }

    public function down(): void
    {
        if (! Schema::hasColumn('households', 'institution_id')) {
            return;
        }

        Schema::table('households', function (Blueprint $table): void {
            $table->dropForeign('households_institution_fk');
            $table->dropIndex('households_tenant_institution_idx');
            $table->dropColumn('institution_id');
        });
    }
};
