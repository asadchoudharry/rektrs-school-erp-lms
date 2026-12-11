<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academic_sessions', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'institution_id', 'campus_id', 'id'], 'report_config_session_scope_unique');
        });

        Schema::create('student_report_configurations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('institution_id');
            $table->uuid('campus_id');
            $table->uuid('academic_session_id');
            $table->foreignUuid('requested_by')->constrained('users')->restrictOnDelete();
            $table->string('report_type', 24);
            $table->string('format', 8);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'institution_id', 'campus_id', 'academic_session_id', 'requested_by', 'report_type', 'format'], 'report_config_selection_unique');
            $table->foreign(['tenant_id', 'institution_id', 'campus_id', 'academic_session_id'], 'report_config_session_scope_fk')
                ->references(['tenant_id', 'institution_id', 'campus_id', 'id'])->on('academic_sessions')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE student_report_configurations ADD CONSTRAINT report_config_type_check CHECK (report_type IN ('report_card', 'marksheet', 'transcript'))");
        DB::statement("ALTER TABLE student_report_configurations ADD CONSTRAINT report_config_format_check CHECK (format IN ('pdf', 'xlsx', 'csv'))");
        DB::statement('ALTER TABLE student_report_configurations ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE student_report_configurations FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON student_report_configurations USING (tenant_id::text = nullif(current_setting('app.tenant_id', true), '')) WITH CHECK (tenant_id::text = nullif(current_setting('app.tenant_id', true), ''))");
    }

    public function down(): void
    {
        Schema::dropIfExists('student_report_configurations');
        Schema::table('academic_sessions', function (Blueprint $table): void {
            $table->dropUnique('report_config_session_scope_unique');
        });
    }
};
