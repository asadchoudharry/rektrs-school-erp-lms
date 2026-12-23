<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'institution_id', 'sport_id', 'id'], 'sports_schedule_team_scope_unique');
        });

        Schema::create('sporting_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('institution_id');
            $table->uuid('sport_id');
            $table->string('name', 120);
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('request_key', 64);
            $table->string('request_checksum', 64);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'institution_id', 'request_key'], 'sport_event_request_unique');
            $table->unique(['tenant_id', 'institution_id', 'sport_id', 'id'], 'sport_event_scope_unique');
            $table->foreign(['tenant_id', 'institution_id', 'sport_id'], 'sport_event_sport_fk')->references(['tenant_id', 'institution_id', 'id'])->on('sports')->restrictOnDelete();
            $table->index(['tenant_id', 'institution_id', 'starts_at']);
        });

        Schema::create('competitions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('institution_id');
            $table->uuid('sport_id');
            $table->uuid('sporting_event_id');
            $table->uuid('team_id');
            $table->string('name', 120);
            $table->string('request_key', 64);
            $table->string('request_checksum', 64);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'institution_id', 'request_key'], 'sport_comp_request_unique');
            $table->unique(['tenant_id', 'institution_id', 'sporting_event_id', 'team_id', 'name'], 'sport_comp_entry_unique');
            $table->foreign(['tenant_id', 'institution_id', 'sport_id', 'sporting_event_id'], 'sport_comp_event_fk')->references(['tenant_id', 'institution_id', 'sport_id', 'id'])->on('sporting_events')->restrictOnDelete();
            $table->foreign(['tenant_id', 'institution_id', 'sport_id', 'team_id'], 'sport_comp_team_fk')->references(['tenant_id', 'institution_id', 'sport_id', 'id'])->on('teams')->restrictOnDelete();
        });

        Schema::create('practice_schedules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('institution_id');
            $table->uuid('sport_id');
            $table->uuid('team_id');
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('request_key', 64);
            $table->string('request_checksum', 64);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'institution_id', 'request_key'], 'sport_practice_request_unique');
            $table->foreign(['tenant_id', 'institution_id', 'sport_id', 'team_id'], 'sport_practice_team_fk')->references(['tenant_id', 'institution_id', 'sport_id', 'id'])->on('teams')->restrictOnDelete();
            $table->index(['tenant_id', 'institution_id', 'team_id', 'starts_at']);
        });

        foreach (['sporting_events', 'practice_schedules'] as $name) {
            DB::statement("ALTER TABLE {$name} ADD CHECK (ends_at > starts_at)");
        }

        foreach (['sporting_events', 'competitions', 'practice_schedules'] as $name) {
            DB::statement("ALTER TABLE {$name} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$name} FORCE ROW LEVEL SECURITY");
            DB::statement("CREATE POLICY tenant_isolation ON {$name} USING (tenant_id::text = nullif(current_setting('app.tenant_id', true), '')) WITH CHECK (tenant_id::text = nullif(current_setting('app.tenant_id', true), ''))");
        }
    }

    public function down(): void
    {
        foreach (['practice_schedules', 'competitions', 'sporting_events'] as $name) {
            Schema::dropIfExists($name);
        }
        Schema::table('teams', function (Blueprint $table): void {
            $table->dropUnique('sports_schedule_team_scope_unique');
        });
    }
};
