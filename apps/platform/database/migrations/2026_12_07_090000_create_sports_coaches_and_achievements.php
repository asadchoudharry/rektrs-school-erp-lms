<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'institution_id', 'id'], 'sports_employee_scope_unique');
        });

        Schema::table('competitions', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'institution_id', 'sport_id', 'id'], 'sports_competition_scope_unique');
        });

        Schema::create('team_coach_assignments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('institution_id');
            $table->uuid('team_id');
            $table->uuid('employee_id');
            $table->string('role', 16);
            $table->string('request_key', 64);
            $table->string('request_checksum', 64);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'institution_id', 'request_key'], 'sports_coach_request_unique');
            $table->unique(['tenant_id', 'institution_id', 'team_id', 'role'], 'sports_coach_team_role_unique');
            $table->unique(['tenant_id', 'institution_id', 'team_id', 'employee_id'], 'sports_coach_team_employee_unique');
            $table->index(['tenant_id', 'institution_id', 'employee_id'], 'sports_coach_employee_scope_idx');
            $table->foreign(['tenant_id', 'institution_id', 'team_id'], 'sports_coach_team_fk')
                ->references(['tenant_id', 'institution_id', 'id'])->on('teams')->restrictOnDelete();
            $table->foreign(['tenant_id', 'institution_id', 'employee_id'], 'sports_coach_employee_fk')
                ->references(['tenant_id', 'institution_id', 'id'])->on('employees')->restrictOnDelete();
        });

        Schema::create('sport_achievements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('institution_id');
            $table->uuid('sport_id');
            $table->uuid('competition_id');
            $table->string('name', 120);
            $table->unsignedSmallInteger('year');
            $table->string('medal', 16);
            $table->string('request_key', 64);
            $table->string('request_checksum', 64);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'institution_id', 'request_key'], 'sports_achievement_request_unique');
            $table->index(['tenant_id', 'institution_id', 'sport_id', 'year']);
            $table->foreign(['tenant_id', 'institution_id', 'sport_id'], 'sports_achievement_sport_fk')
                ->references(['tenant_id', 'institution_id', 'id'])->on('sports')->restrictOnDelete();
            $table->foreign(['tenant_id', 'institution_id', 'sport_id', 'competition_id'], 'sports_achievement_competition_fk')
                ->references(['tenant_id', 'institution_id', 'sport_id', 'id'])->on('competitions')->restrictOnDelete();
        });

        foreach (['team_coach_assignments', 'sport_achievements'] as $name) {
            DB::statement("ALTER TABLE {$name} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$name} FORCE ROW LEVEL SECURITY");
            DB::statement("CREATE POLICY tenant_isolation ON {$name} USING (tenant_id::text = nullif(current_setting('app.tenant_id', true), '')) WITH CHECK (tenant_id::text = nullif(current_setting('app.tenant_id', true), ''))");
        }

        DB::statement("ALTER TABLE team_coach_assignments ADD CHECK (role IN ('head', 'assistant'))");
        DB::statement("ALTER TABLE sport_achievements ADD CHECK (medal IN ('gold', 'silver', 'trophy'))");
        DB::statement('ALTER TABLE sport_achievements ADD CHECK (year BETWEEN 1900 AND 2100)');
    }

    public function down(): void
    {
        Schema::dropIfExists('sport_achievements');
        Schema::dropIfExists('team_coach_assignments');
        Schema::table('competitions', function (Blueprint $table): void {
            $table->dropUnique('sports_competition_scope_unique');
        });
        Schema::table('employees', function (Blueprint $table): void {
            $table->dropUnique('sports_employee_scope_unique');
        });
    }
};
