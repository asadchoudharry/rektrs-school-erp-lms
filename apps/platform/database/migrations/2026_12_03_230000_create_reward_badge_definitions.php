<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reward_badge_definitions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('institution_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('icon', 24);
            $table->string('criteria', 250);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'institution_id', 'name'], 'reward_badge_name_unique');
        });

        DB::statement("ALTER TABLE reward_badge_definitions ADD CONSTRAINT reward_badge_icon CHECK (icon IN ('medal', 'trophy', 'star'))");
        DB::statement('ALTER TABLE reward_badge_definitions ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE reward_badge_definitions FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON reward_badge_definitions USING (tenant_id::text = nullif(current_setting('app.tenant_id', true), '') AND EXISTS (SELECT 1 FROM institutions i WHERE i.id = institution_id AND i.tenant_id = reward_badge_definitions.tenant_id)) WITH CHECK (tenant_id::text = nullif(current_setting('app.tenant_id', true), '') AND EXISTS (SELECT 1 FROM institutions i WHERE i.id = institution_id AND i.tenant_id = reward_badge_definitions.tenant_id))");
    }

    public function down(): void
    {
        Schema::dropIfExists('reward_badge_definitions');
    }
};
