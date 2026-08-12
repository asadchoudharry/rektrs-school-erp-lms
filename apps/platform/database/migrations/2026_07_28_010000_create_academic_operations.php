<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('timetable_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('academic_session_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('academic_section_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('subject_offering_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('teacher_membership_id')->nullable()->constrained('tenant_memberships')->nullOnDelete();
            $table->string('room_code', 80)->nullable();
            $table->unsignedTinyInteger('weekday');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->string('status', 24)->default('scheduled')->index();
            $table->unsignedInteger('version')->default(1);
            $table->text('notes')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['tenant_id', 'campus_id', 'weekday', 'starts_at']);
            $table->index(['tenant_id', 'teacher_membership_id', 'weekday']);
            $table->index(['tenant_id', 'room_code', 'weekday']);
        });

        Schema::create('timetable_conflicts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('timetable_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('conflicting_entry_id')->nullable()->constrained('timetable_entries')->cascadeOnDelete();
            $table->string('conflict_type', 40)->index();
            $table->string('severity', 20)->default('blocking');
            $table->string('status', 24)->default('open')->index();
            $table->jsonb('details')->nullable();
            $table->foreignUuid('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();
            $table->unique([
                'tenant_id',
                'timetable_entry_id',
                'conflicting_entry_id',
                'conflict_type',
            ], 'timetable_conflicts_unique_pair');
        });

        Schema::create('timetable_substitutions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('timetable_entry_id')->constrained()->cascadeOnDelete();
            $table->date('occurs_on');
            $table->foreignUuid('original_teacher_membership_id')->nullable()->constrained('tenant_memberships')->nullOnDelete();
            $table->foreignUuid('replacement_teacher_membership_id')->nullable()->constrained('tenant_memberships')->nullOnDelete();
            $table->string('status', 24)->default('proposed')->index();
            $table->string('reason', 250);
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'timetable_entry_id', 'occurs_on']);
        });

        Schema::create('attendance_registers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('academic_session_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('academic_section_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('subject_offering_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('timetable_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->date('attendance_on');
            $table->string('scope', 24);
            $table->string('status', 24)->default('draft')->index();
            $table->unsignedInteger('present_count')->default(0);
            $table->unsignedInteger('absent_count')->default(0);
            $table->unsignedInteger('late_count')->default(0);
            $table->unsignedInteger('excused_count')->default(0);
            $table->foreignUuid('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('submitted_at')->nullable();
            $table->foreignUuid('locked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('locked_at')->nullable();
            $table->timestampsTz();
            $table->unique([
                'tenant_id',
                'academic_section_id',
                'subject_offering_id',
                'attendance_on',
                'scope',
            ], 'attendance_registers_scope_unique');
        });

        Schema::create('attendance_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('attendance_register_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('enrollment_id')->constrained()->cascadeOnDelete();
            $table->string('status', 24)->index();
            $table->string('source', 24)->default('manual');
            $table->string('source_event_id', 120)->nullable();
            $table->unsignedSmallInteger('late_minutes')->default(0);
            $table->string('reason', 250)->nullable();
            $table->timestampTz('recorded_at');
            $table->foreignUuid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'attendance_register_id', 'enrollment_id']);
            $table->unique(['tenant_id', 'source_event_id']);
        });

        Schema::create('attendance_corrections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('attendance_entry_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 24);
            $table->string('to_status', 24);
            $table->string('reason', 250);
            $table->string('status', 24)->default('pending')->index();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('grade_scales', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('code', 40);
            $table->jsonb('bands');
            $table->boolean('is_default')->default(false);
            $table->string('status', 24)->default('active');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'institution_id', 'code']);
        });

        Schema::create('exams', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('academic_session_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('grade_scale_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 160);
            $table->string('code', 60);
            $table->string('exam_type', 40)->default('term');
            $table->string('status', 24)->default('draft')->index();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedSmallInteger('weight_basis_points')->default(10000);
            $table->foreignUuid('marks_locked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('marks_locked_at')->nullable();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->foreignUuid('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'academic_session_id', 'code']);
        });

        Schema::create('exam_assessments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('academic_section_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('subject_offering_id')->constrained()->cascadeOnDelete();
            $table->string('title', 160);
            $table->unsignedInteger('maximum_marks_scaled');
            $table->unsignedInteger('pass_marks_scaled');
            $table->unsignedSmallInteger('weight_basis_points')->default(10000);
            $table->dateTimeTz('starts_at')->nullable();
            $table->dateTimeTz('ends_at')->nullable();
            $table->string('room_code', 80)->nullable();
            $table->string('status', 24)->default('scheduled')->index();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'exam_id', 'academic_section_id', 'subject_offering_id']);
        });

        Schema::create('assessment_results', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('exam_assessment_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('enrollment_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('marks_scaled')->nullable();
            $table->unsignedSmallInteger('percentage_basis_points')->nullable();
            $table->string('grade_code', 20)->nullable();
            $table->unsignedInteger('grade_points_scaled')->nullable();
            $table->string('attendance_status', 24)->default('present');
            $table->string('status', 24)->default('draft')->index();
            $table->unsignedInteger('version')->default(1);
            $table->foreignUuid('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('entered_at')->nullable();
            $table->text('teacher_remark')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'exam_assessment_id', 'enrollment_id']);
        });

        Schema::create('result_publications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('exam_id')->constrained()->cascadeOnDelete();
            $table->string('audience', 40)->default('students_and_guardians');
            $table->string('status', 24)->default('scheduled')->index();
            $table->timestampTz('scheduled_for')->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->jsonb('delivery_channels')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'exam_id', 'audience']);
        });

        Schema::create('academic_report_jobs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('report_type', 80)->index();
            $table->string('format', 16);
            $table->string('purpose', 180);
            $table->jsonb('filters');
            $table->string('status', 24)->default('queued')->index();
            $table->string('artifact_disk', 40)->nullable();
            $table->string('artifact_path', 500)->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                "CREATE UNIQUE INDEX attendance_registers_daily_unique ".
                "ON attendance_registers (tenant_id, academic_section_id, attendance_on, scope) ".
                "WHERE subject_offering_id IS NULL",
            );

            foreach ($this->tenantTables() as $table) {
                DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
                DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
                DB::statement(
                    "CREATE POLICY tenant_isolation ON {$table} ".
                    "USING (tenant_id::text = current_setting('app.tenant_id', true)) ".
                    "WITH CHECK (tenant_id::text = current_setting('app.tenant_id', true))",
                );
            }
        }
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS attendance_registers_daily_unique');

        foreach (array_reverse($this->tenantTables()) as $table) {
            Schema::dropIfExists($table);
        }
    }

    /** @return list<string> */
    private function tenantTables(): array
    {
        return [
            'timetable_entries',
            'timetable_conflicts',
            'timetable_substitutions',
            'attendance_registers',
            'attendance_entries',
            'attendance_corrections',
            'grade_scales',
            'exams',
            'exam_assessments',
            'assessment_results',
            'result_publications',
            'academic_report_jobs',
        ];
    }
};
