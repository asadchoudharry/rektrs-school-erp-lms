<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrollments', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'academic_session_id', 'student_id']);
            $table->dropUnique('enrollments_roll_number_unique');
        });

        DB::statement(
            'CREATE UNIQUE INDEX enrollments_one_active_student_session '.
            'ON enrollments (tenant_id, academic_session_id, student_id) '.
            "WHERE status = 'active' AND ended_on IS NULL",
        );
        DB::statement(
            'CREATE UNIQUE INDEX enrollments_one_active_roll_number '.
            'ON enrollments (tenant_id, academic_session_id, academic_section_id, roll_number) '.
            "WHERE status = 'active' AND ended_on IS NULL AND roll_number IS NOT NULL",
        );

        Schema::create('sis_migration_batches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('source_name', 180);
            $table->char('source_fingerprint', 64);
            $table->timestampTz('sanitized_at');
            $table->string('status', 24)->index();
            $table->jsonb('expected_counts');
            $table->jsonb('observed_counts');
            $table->unsignedInteger('review_count')->default(0);
            $table->foreignUuid('initiated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'source_fingerprint']);
        });

        Schema::create('sis_reconciliation_checks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('batch_id')->constrained('sis_migration_batches')->cascadeOnDelete();
            $table->string('check_name', 120);
            $table->unsignedBigInteger('source_count')->nullable();
            $table->unsignedBigInteger('target_count')->nullable();
            $table->bigInteger('difference')->nullable();
            $table->string('status', 24)->index();
            $table->jsonb('details')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['tenant_id', 'batch_id', 'check_name']);
        });

        Schema::create('sis_migration_review_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('batch_id')->constrained('sis_migration_batches')->cascadeOnDelete();
            $table->string('severity', 24)->index();
            $table->string('issue_type', 100)->index();
            $table->string('source_table', 80);
            $table->string('source_id', 120)->nullable();
            $table->jsonb('payload')->nullable();
            $table->string('resolution_status', 24)->default('open')->index();
            $table->foreignUuid('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();
            $table->index(['tenant_id', 'batch_id', 'resolution_status']);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach ([
                'academic_sessions',
                'academic_programs',
                'academic_classes',
                'academic_sections',
                'subjects',
                'subject_offerings',
                'households',
                'guardians',
                'students',
                'student_guardians',
                'enrollments',
                'student_lifecycle_events',
                'legacy_record_links',
                'sis_migration_batches',
                'sis_reconciliation_checks',
                'sis_migration_review_items',
            ] as $table) {
                DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
                DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            }

            foreach ([
                'sis_migration_batches',
                'sis_reconciliation_checks',
                'sis_migration_review_items',
            ] as $table) {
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
        if (DB::getDriverName() === 'pgsql') {
            foreach ([
                'academic_sessions',
                'academic_programs',
                'academic_classes',
                'academic_sections',
                'subjects',
                'subject_offerings',
                'households',
                'guardians',
                'students',
                'student_guardians',
                'enrollments',
                'student_lifecycle_events',
                'legacy_record_links',
            ] as $table) {
                DB::statement("ALTER TABLE {$table} NO FORCE ROW LEVEL SECURITY");
            }
        }

        Schema::dropIfExists('sis_migration_review_items');
        Schema::dropIfExists('sis_reconciliation_checks');
        Schema::dropIfExists('sis_migration_batches');

        DB::statement('DROP INDEX IF EXISTS enrollments_one_active_roll_number');
        DB::statement('DROP INDEX IF EXISTS enrollments_one_active_student_session');

        Schema::table('enrollments', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'academic_session_id', 'student_id']);
            $table->unique([
                'tenant_id',
                'academic_session_id',
                'academic_section_id',
                'roll_number',
            ], 'enrollments_roll_number_unique');
        });
    }
};
