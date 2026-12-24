<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql' || ! Schema::hasTable('sis_portal_identities')) {
            return;
        }

        DB::statement('ALTER TABLE sis_portal_identities ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE sis_portal_identities FORCE ROW LEVEL SECURITY');
        DB::statement('DROP POLICY IF EXISTS tenant_isolation ON sis_portal_identities');
        DB::statement(
            'CREATE POLICY tenant_isolation ON sis_portal_identities '.
            'AS PERMISSIVE FOR ALL '.
            "USING (tenant_id::text = nullif(current_setting('app.tenant_id', true), '')) ".
            "WITH CHECK (tenant_id::text = nullif(current_setting('app.tenant_id', true), ''))",
        );
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql' || ! Schema::hasTable('sis_portal_identities')) {
            return;
        }

        DB::statement('DROP POLICY IF EXISTS tenant_isolation ON sis_portal_identities');
        DB::statement(
            'CREATE POLICY tenant_isolation ON sis_portal_identities '.
            "USING (tenant_id::text = current_setting('app.tenant_id', true)) ".
            "WITH CHECK (tenant_id::text = current_setting('app.tenant_id', true))",
        );
    }
};
