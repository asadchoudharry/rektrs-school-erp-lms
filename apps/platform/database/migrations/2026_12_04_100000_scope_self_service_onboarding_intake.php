<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Global pre-tenant intake; the provisioned school is a reference.
        Schema::table('self_service_onboarding_requests', function (Blueprint $table): void {
            $table->renameColumn('tenant_id', 'provisioned_tenant_id');
        });
        DB::statement('ALTER TABLE self_service_onboarding_requests ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE self_service_onboarding_requests FORCE ROW LEVEL SECURITY');
        DB::statement(<<<'SQL'
            CREATE POLICY self_service_intake_scope ON self_service_onboarding_requests
            AS PERMISSIVE FOR ALL
            USING (
                key_hash = nullif(current_setting('app.onboarding_key_hash', true), '')
                OR id::text = nullif(current_setting('app.onboarding_request_id', true), '')
                OR provisioned_tenant_id::text = nullif(current_setting('app.tenant_id', true), '')
            )
            WITH CHECK (
                key_hash = nullif(current_setting('app.onboarding_key_hash', true), '')
                OR id::text = nullif(current_setting('app.onboarding_request_id', true), '')
            )
            SQL);
        DB::statement(<<<'SQL'
            CREATE POLICY self_service_intake_delete ON self_service_onboarding_requests
            AS RESTRICTIVE FOR DELETE
            USING (
                key_hash = nullif(current_setting('app.onboarding_key_hash', true), '')
                OR id::text = nullif(current_setting('app.onboarding_request_id', true), '')
                OR provisioned_tenant_id::text = nullif(current_setting('app.tenant_id', true), '')
            )
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP POLICY IF EXISTS self_service_intake_delete ON self_service_onboarding_requests');
        DB::statement('DROP POLICY IF EXISTS self_service_intake_scope ON self_service_onboarding_requests');
        DB::statement('ALTER TABLE self_service_onboarding_requests NO FORCE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE self_service_onboarding_requests DISABLE ROW LEVEL SECURITY');
        Schema::table('self_service_onboarding_requests', function (Blueprint $table): void {
            $table->renameColumn('provisioned_tenant_id', 'tenant_id');
        });
    }
};
