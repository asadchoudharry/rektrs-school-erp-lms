<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'institution_id', 'id'], 'sports_student_scope_unique');
        });
        Schema::table('institutions', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'id'], 'sports_institution_scope_unique');
        });

        foreach (['sports', 'teams', 'team_memberships'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name): void {
                $table->uuid('id')->primary();
                $table->uuid('tenant_id');
                $table->uuid('institution_id');
                $table->string('request_key', 64);
                $table->string('request_checksum', 64);
                $table->timestampsTz();
                $table->unique(['tenant_id', 'institution_id', 'id']);
                $table->unique(['tenant_id', 'institution_id', 'request_key']);
                $table->foreign(['tenant_id', 'institution_id'])->references(['tenant_id', 'id'])->on('institutions')->restrictOnDelete();

                if ($name !== 'team_memberships') {
                    $table->string('name', 120);
                }
                if ($name === 'sports') {
                    $table->unique(['tenant_id', 'institution_id', 'name']);
                }
                if ($name === 'teams') {
                    $table->uuid('sport_id');
                    $table->foreign(['tenant_id', 'institution_id', 'sport_id'])->references(['tenant_id', 'institution_id', 'id'])->on('sports')->restrictOnDelete();
                    $table->unique(['tenant_id', 'institution_id', 'sport_id', 'name'], 'sports_team_name_unique');
                }
                if ($name === 'team_memberships') {
                    $table->uuid('team_id');
                    $table->uuid('student_id');
                    $table->foreign(['tenant_id', 'institution_id', 'team_id'])->references(['tenant_id', 'institution_id', 'id'])->on('teams')->restrictOnDelete();
                    $table->foreign(['tenant_id', 'institution_id', 'student_id'])->references(['tenant_id', 'institution_id', 'id'])->on('students')->restrictOnDelete();
                    $table->unique(['tenant_id', 'institution_id', 'team_id', 'student_id'], 'sports_membership_unique');
                }
            });
            DB::statement("ALTER TABLE {$name} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$name} FORCE ROW LEVEL SECURITY");
            DB::statement("CREATE POLICY tenant_isolation ON {$name} USING (tenant_id::text = nullif(current_setting('app.tenant_id', true), '')) WITH CHECK (tenant_id::text = nullif(current_setting('app.tenant_id', true), ''))");
        }
    }

    public function down(): void
    {
        foreach (['team_memberships', 'teams', 'sports'] as $name) {
            Schema::dropIfExists($name);
        }
        Schema::table('students', function (Blueprint $table): void {
            $table->dropUnique('sports_student_scope_unique');
        });
        Schema::table('institutions', function (Blueprint $table): void {
            $table->dropUnique('sports_institution_scope_unique');
        });
    }
};
