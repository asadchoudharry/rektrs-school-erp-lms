<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('institutions', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'id'], 'reward_badge_institution_scope_unique');
        });

        Schema::create('reward_badge_definitions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('institution_id');
            $table->foreign(['tenant_id', 'institution_id'], 'reward_badge_institution_scope_foreign')
                ->references(['tenant_id', 'id'])
                ->on('institutions')
                ->restrictOnDelete();
            $table->string('name', 120);
            $table->string('icon', 24);
            $table->string('criteria', 250);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'institution_id', 'name'], 'reward_badge_name_unique');
        });

        DB::statement("ALTER TABLE reward_badge_definitions ADD CONSTRAINT reward_badge_icon CHECK (icon IN ('medal', 'trophy', 'star'))");
        DB::statement('ALTER TABLE reward_badge_definitions ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE reward_badge_definitions FORCE ROW LEVEL SECURITY');
        DB::statement(
            'CREATE POLICY tenant_isolation ON reward_badge_definitions '.
            'AS PERMISSIVE FOR ALL '.
            "USING (tenant_id::text = nullif(current_setting('app.tenant_id', true), '')) ".
            "WITH CHECK (tenant_id::text = nullif(current_setting('app.tenant_id', true), ''))",
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('reward_badge_definitions');
        Schema::table('institutions', function (Blueprint $table): void {
            $table->dropUnique('reward_badge_institution_scope_unique');
        });
    }
};
