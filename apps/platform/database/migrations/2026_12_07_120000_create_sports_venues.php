<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sport_venues', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('institution_id');
            $table->string('name', 120);
            $table->string('request_key', 64);
            $table->string('request_checksum', 64);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'institution_id', 'id'], 'sports_venue_scope_unique');
            $table->unique(['tenant_id', 'institution_id', 'request_key'], 'sports_venue_request_unique');
            $table->unique(['tenant_id', 'institution_id', 'name'], 'sports_venue_name_unique');
            $table->foreign(['tenant_id', 'institution_id'], 'sports_venue_institution_fk')
                ->references(['tenant_id', 'id'])->on('institutions')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE sport_venues ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE sport_venues FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON sport_venues USING (tenant_id::text = nullif(current_setting('app.tenant_id', true), '')) WITH CHECK (tenant_id::text = nullif(current_setting('app.tenant_id', true), ''))");

        foreach (['sporting_events', 'practice_schedules'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name): void {
                $table->uuid('venue_id')->nullable();
                $table->foreign(['tenant_id', 'institution_id', 'venue_id'], $name.'_venue_scope_fk')
                    ->references(['tenant_id', 'institution_id', 'id'])->on('sport_venues')->restrictOnDelete();
                $table->index(['tenant_id', 'institution_id', 'venue_id'], $name.'_venue_scope_idx');
            });
        }
    }

    public function down(): void
    {
        foreach (['sporting_events', 'practice_schedules'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name): void {
                $table->dropForeign($name.'_venue_scope_fk');
                $table->dropIndex($name.'_venue_scope_idx');
                $table->dropColumn('venue_id');
            });
        }

        Schema::dropIfExists('sport_venues');
    }
};
