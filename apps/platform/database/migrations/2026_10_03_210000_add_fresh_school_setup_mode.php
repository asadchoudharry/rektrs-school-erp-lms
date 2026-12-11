<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_onboarding_runs', function (Blueprint $table): void {
            // Historical runs keep their original contract; new provisioning explicitly selects fresh_start.
            $table->string('data_setup_mode', 20)->default('legacy_import');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE tenant_onboarding_runs ADD CONSTRAINT tenant_onboarding_data_mode_check CHECK (data_setup_mode IN ('fresh_start', 'legacy_import'))");
        }
    }

    public function down(): void
    {
        if (DB::table('tenant_onboarding_runs')->where('data_setup_mode', 'fresh_start')->exists()) {
            throw new LogicException('Fresh school setup contracts must be preserved before rolling back this migration.');
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE tenant_onboarding_runs DROP CONSTRAINT tenant_onboarding_data_mode_check');
        }
        Schema::table('tenant_onboarding_runs', function (Blueprint $table): void {
            $table->dropColumn('data_setup_mode');
        });
    }
};
