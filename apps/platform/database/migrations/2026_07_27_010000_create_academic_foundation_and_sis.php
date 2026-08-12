<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_sessions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->constrained()->cascadeOnDelete();
            $table->string('code', 40);
            $table->string('name', 120);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 24)->index();
            $table->boolean('is_current')->default(false);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'campus_id', 'code']);
            $table->index(['tenant_id', 'campus_id', 'status', 'is_current']);
        });

        Schema::create('academic_programs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->string('code', 40);
            $table->string('name', 140);
            $table->string('kind', 40)->default('school');
            $table->string('status', 24)->index();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'institution_id', 'code']);
        });

        Schema::create('academic_classes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('academic_program_id')->constrained()->cascadeOnDelete();
            $table->string('code', 40);
            $table->string('name', 120);
            $table->unsignedSmallInteger('sequence');
            $table->string('status', 24)->index();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'academic_program_id', 'code']);
        });

        Schema::create('academic_sections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('academic_class_id')->constrained()->cascadeOnDelete();
            $table->string('code', 40);
            $table->string('name', 120);
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->string('status', 24)->index();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'campus_id', 'academic_class_id', 'code']);
        });

        Schema::create('subjects', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->string('code', 40);
            $table->string('name', 140);
            $table->string('subject_type', 32)->default('theory');
            $table->string('status', 24)->index();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'institution_id', 'code']);
        });

        Schema::create('subject_offerings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('academic_session_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('academic_section_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('teacher_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('credits', 6, 2)->nullable();
            $table->string('status', 24)->index();
            $table->timestampsTz();
            $table->unique([
                'tenant_id',
                'academic_session_id',
                'academic_section_id',
                'subject_id',
            ], 'subject_offerings_scope_unique');
        });

        Schema::create('households', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('household_number', 60);
            $table->string('display_name', 180);
            $table->string('primary_language', 12)->nullable();
            $table->string('status', 24)->index();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'household_number']);
        });

        Schema::create('guardians', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $table->string('given_name', 100);
            $table->string('family_name', 100)->nullable();
            $table->text('email_ciphertext')->nullable();
            $table->char('email_hash', 64)->nullable()->index();
            $table->text('phone_ciphertext')->nullable();
            $table->char('phone_hash', 64)->nullable()->index();
            $table->string('status', 24)->index();
            $table->timestampsTz();
            $table->index(['tenant_id', 'household_id', 'status']);
        });

        Schema::create('students', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('household_id')->nullable()->constrained()->nullOnDelete();
            $table->string('student_number', 80);
            $table->string('given_name', 100);
            $table->string('middle_name', 100)->nullable();
            $table->string('family_name', 100)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 40)->nullable();
            $table->text('email_ciphertext')->nullable();
            $table->char('email_hash', 64)->nullable()->index();
            $table->text('phone_ciphertext')->nullable();
            $table->char('phone_hash', 64)->nullable()->index();
            $table->date('admitted_on');
            $table->string('status', 24)->index();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'student_number']);
            $table->index(['tenant_id', 'institution_id', 'status']);
        });

        Schema::create('student_guardians', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('student_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('guardian_id')->constrained()->cascadeOnDelete();
            $table->string('relationship', 60);
            $table->boolean('is_primary')->default(false);
            $table->boolean('has_financial_responsibility')->default(false);
            $table->boolean('can_pick_up')->default(false);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'student_id', 'guardian_id']);
        });

        Schema::create('enrollments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('academic_session_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('academic_section_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('student_id')->constrained()->cascadeOnDelete();
            $table->string('roll_number', 60)->nullable();
            $table->string('status', 24)->index();
            $table->date('started_on');
            $table->date('ended_on')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'academic_session_id', 'student_id']);
            $table->unique([
                'tenant_id',
                'academic_session_id',
                'academic_section_id',
                'roll_number',
            ], 'enrollments_roll_number_unique');
        });

        Schema::create('student_lifecycle_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('student_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('enrollment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_type', 50)->index();
            $table->string('reason', 250)->nullable();
            $table->jsonb('metadata')->nullable();
            $table->timestampTz('occurred_at')->index();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['tenant_id', 'student_id', 'occurred_at']);
        });

        Schema::create('legacy_record_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('source_system', 60);
            $table->string('source_table', 80);
            $table->string('source_id', 120);
            $table->string('target_type', 100);
            $table->uuid('target_id');
            $table->uuid('migration_batch_id')->nullable()->index();
            $table->jsonb('metadata')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(
                ['tenant_id', 'source_system', 'source_table', 'source_id'],
                'legacy_record_source_unique',
            );
            $table->index(['tenant_id', 'target_type', 'target_id']);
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
            ] as $table) {
                DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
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
        Schema::dropIfExists('legacy_record_links');
        Schema::dropIfExists('student_lifecycle_events');
        Schema::dropIfExists('enrollments');
        Schema::dropIfExists('student_guardians');
        Schema::dropIfExists('students');
        Schema::dropIfExists('guardians');
        Schema::dropIfExists('households');
        Schema::dropIfExists('subject_offerings');
        Schema::dropIfExists('subjects');
        Schema::dropIfExists('academic_sections');
        Schema::dropIfExists('academic_classes');
        Schema::dropIfExists('academic_programs');
        Schema::dropIfExists('academic_sessions');
    }
};
