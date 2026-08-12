<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_attendance_registers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->constrained()->cascadeOnDelete();
            $table->date('attendance_on');
            $table->string('scope', 24)->default('daily');
            $table->string('status', 24)->default('submitted')->index();
            $table->unsignedInteger('present_count')->default(0);
            $table->unsignedInteger('absent_count')->default(0);
            $table->unsignedInteger('late_count')->default(0);
            $table->unsignedInteger('leave_count')->default(0);
            $table->foreignUuid('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'campus_id', 'attendance_on', 'scope']);
        });

        Schema::create('staff_attendance_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('staff_attendance_register_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('tenant_membership_id')->constrained()->cascadeOnDelete();
            $table->string('status', 24)->index();
            $table->string('source', 24)->default('manual');
            $table->string('source_event_id', 120)->nullable();
            $table->unsignedSmallInteger('late_minutes')->default(0);
            $table->unsignedInteger('worked_minutes')->nullable();
            $table->string('reason', 250)->nullable();
            $table->timestampTz('recorded_at');
            $table->foreignUuid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique([
                'tenant_id',
                'staff_attendance_register_id',
                'tenant_membership_id',
            ], 'staff_attendance_entries_register_member_unique');
            $table->unique(['tenant_id', 'source_event_id']);
        });

        Schema::create('staff_attendance_corrections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('staff_attendance_entry_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 24);
            $table->string('to_status', 24);
            $table->string('reason', 250);
            $table->string('status', 24)->default('pending')->index();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decision_reason', 250)->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
        });

        Schema::table('timetable_substitutions', function (Blueprint $table): void {
            $table->foreignUuid('requested_by')->nullable()->after('reason')->constrained('users')->nullOnDelete();
            $table->jsonb('availability_snapshot')->nullable()->after('requested_by');
            $table->foreignUuid('rejected_by')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
            $table->timestampTz('rejected_at')->nullable()->after('rejected_by');
            $table->string('decision_reason', 250)->nullable()->after('rejected_at');
        });

        Schema::table('exams', function (Blueprint $table): void {
            $table->string('board_code', 40)->nullable()->after('exam_type');
            $table->unsignedInteger('setup_version')->default(1)->after('board_code');
            $table->text('instructions')->nullable()->after('weight_basis_points');
            $table->timestampTz('registration_locked_at')->nullable()->after('instructions');
        });

        Schema::create('assessment_extensions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('exam_assessment_id')->constrained()->cascadeOnDelete();
            $table->string('extension_type', 32)->index();
            $table->string('provider_code', 80)->nullable();
            $table->jsonb('configuration');
            $table->string('status', 24)->default('active')->index();
            $table->unsignedInteger('version')->default(1);
            $table->timestampsTz();
            $table->unique([
                'tenant_id',
                'exam_assessment_id',
                'extension_type',
            ], 'assessment_extensions_type_unique');
        });

        Schema::create('online_assessment_attempts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('assessment_extension_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('enrollment_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('attempt_number')->default(1);
            $table->string('status', 24)->default('started')->index();
            $table->timestampTz('started_at');
            $table->timestampTz('submitted_at')->nullable();
            $table->unsignedInteger('score_scaled')->nullable();
            $table->string('proctor_evidence_hash', 64)->nullable();
            $table->string('submission_hash', 64)->nullable();
            $table->jsonb('timing_evidence')->nullable();
            $table->timestampsTz();
            $table->unique([
                'tenant_id',
                'assessment_extension_id',
                'enrollment_id',
                'attempt_number',
            ], 'online_assessment_attempts_unique');
        });

        Schema::create('cbse_observations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('assessment_extension_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('enrollment_id')->constrained()->cascadeOnDelete();
            $table->string('competency_code', 80);
            $table->string('achievement_level', 40);
            $table->jsonb('evidence')->nullable();
            $table->foreignUuid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('recorded_at');
            $table->timestampsTz();
            $table->unique([
                'tenant_id',
                'assessment_extension_id',
                'enrollment_id',
                'competency_code',
            ], 'cbse_observations_competency_unique');
        });

        Schema::table('result_publications', function (Blueprint $table): void {
            $table->boolean('requires_acknowledgement')->default(false)->after('delivery_channels');
        });

        Schema::create('result_acknowledgements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('result_publication_id')->constrained()->cascadeOnDelete();
            $table->string('recipient_type', 24);
            $table->uuid('recipient_id');
            $table->string('channel', 24)->default('portal');
            $table->string('receipt_hash', 64);
            $table->timestampTz('acknowledged_at');
            $table->timestampsTz();
            $table->unique([
                'tenant_id',
                'result_publication_id',
                'recipient_type',
                'recipient_id',
            ], 'result_acknowledgements_recipient_unique');
        });

        Schema::table('academic_report_jobs', function (Blueprint $table): void {
            $table->string('retention_policy', 40)->default('academic_export_24h')->after('purpose');
            $table->string('artifact_checksum', 64)->nullable()->after('artifact_path');
            $table->string('artifact_mime', 120)->nullable()->after('artifact_checksum');
            $table->unsignedBigInteger('artifact_size_bytes')->nullable()->after('artifact_mime');
            $table->timestampTz('completed_at')->nullable()->after('expires_at');
            $table->timestampTz('failed_at')->nullable()->after('completed_at');
            $table->string('failure_code', 80)->nullable()->after('failed_at');
        });

        Schema::create('academic_operations_migration_batches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source_name', 120);
            $table->string('source_fingerprint', 64);
            $table->jsonb('expected_counts');
            $table->jsonb('observed_counts');
            $table->jsonb('checks');
            $table->string('status', 24)->default('review_required')->index();
            $table->foreignUuid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('rehearsed_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'source_fingerprint']);
        });

        Schema::create('academic_operations_migration_reviews', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('academic_operations_migration_batch_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->string('severity', 24)->index();
            $table->string('issue_type', 80)->index();
            $table->string('source_table', 120);
            $table->string('source_id', 120)->nullable();
            $table->jsonb('payload')->nullable();
            $table->string('status', 24)->default('open')->index();
            $table->foreignUuid('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('academic_operation_outbox', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('event_type', 120)->index();
            $table->string('aggregate_type', 80);
            $table->uuid('aggregate_id');
            $table->jsonb('payload');
            $table->string('status', 24)->default('pending')->index();
            $table->timestampTz('available_at');
            $table->timestampTz('published_at')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'event_type', 'aggregate_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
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
        foreach (array_reverse($this->tenantTables()) as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('academic_report_jobs', function (Blueprint $table): void {
            $table->dropColumn([
                'retention_policy',
                'artifact_checksum',
                'artifact_mime',
                'artifact_size_bytes',
                'completed_at',
                'failed_at',
                'failure_code',
            ]);
        });

        Schema::table('result_publications', function (Blueprint $table): void {
            $table->dropColumn('requires_acknowledgement');
        });

        Schema::table('exams', function (Blueprint $table): void {
            $table->dropColumn([
                'board_code',
                'setup_version',
                'instructions',
                'registration_locked_at',
            ]);
        });

        Schema::table('timetable_substitutions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('requested_by');
            $table->dropConstrainedForeignId('rejected_by');
            $table->dropColumn([
                'availability_snapshot',
                'rejected_at',
                'decision_reason',
            ]);
        });
    }

    /** @return list<string> */
    private function tenantTables(): array
    {
        return [
            'staff_attendance_registers',
            'staff_attendance_entries',
            'staff_attendance_corrections',
            'assessment_extensions',
            'online_assessment_attempts',
            'cbse_observations',
            'result_acknowledgements',
            'academic_operations_migration_batches',
            'academic_operations_migration_reviews',
            'academic_operation_outbox',
        ];
    }
};
