<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lms_courses', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('academic_session_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('subject_offering_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 80);
            $table->string('title', 180);
            $table->text('summary')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->string('status', 24)->default('draft')->index();
            $table->string('content_checksum', 64)->nullable();
            $table->jsonb('completion_policy')->default('{}');
            $table->jsonb('standards')->default('[]');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'institution_id', 'code', 'version']);
        });

        Schema::create('lms_course_sections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('lms_course_id')->constrained()->cascadeOnDelete();
            $table->string('title', 180);
            $table->unsignedInteger('position');
            $table->timestampTz('release_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'lms_course_id', 'position']);
        });

        Schema::create('lms_learning_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('lms_course_section_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 32);
            $table->string('title', 180);
            $table->unsignedInteger('position');
            $table->string('content_reference', 500)->nullable();
            $table->string('content_checksum', 64)->nullable();
            $table->string('retention_class', 48)->default('course_content');
            $table->boolean('required')->default(true);
            $table->timestampTz('release_at')->nullable();
            $table->jsonb('metadata')->default('{}');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'lms_course_section_id', 'position']);
        });

        Schema::create('lms_enrollments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('academic_session_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('lms_course_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('student_id')->constrained()->cascadeOnDelete();
            $table->string('cohort_key', 120)->nullable();
            $table->string('enrollment_key', 160);
            $table->string('status', 24)->default('active')->index();
            $table->unsignedInteger('progress_basis_points')->default(0);
            $table->foreignUuid('enrolled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('enrolled_at');
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'enrollment_key']);
            $table->unique(['tenant_id', 'lms_course_id', 'student_id']);
        });

        Schema::create('lms_assignments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('lms_course_id')->constrained()->cascadeOnDelete();
            $table->string('title', 180);
            $table->string('instructions_checksum', 64);
            $table->unsignedInteger('max_score_basis_points')->default(10000);
            $table->unsignedInteger('attempt_limit')->default(1);
            $table->timestampTz('opens_at')->nullable();
            $table->timestampTz('due_at')->nullable();
            $table->string('status', 24)->default('draft')->index();
            $table->jsonb('rubric')->default('{}');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });

        Schema::create('lms_submissions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('lms_assignment_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('student_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('attempt_number');
            $table->string('idempotency_key', 160);
            $table->string('status', 24)->default('submitted')->index();
            $table->string('artifact_reference', 500)->nullable();
            $table->string('artifact_checksum', 64)->nullable();
            $table->string('answer_checksum', 64)->nullable();
            $table->unsignedInteger('score_basis_points')->nullable();
            $table->unsignedInteger('grading_version')->default(0);
            $table->foreignUuid('graded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('submitted_at');
            $table->timestampTz('graded_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'idempotency_key']);
            $table->unique(['tenant_id', 'lms_assignment_id', 'student_id', 'attempt_number'], 'lms_submission_attempt');
        });

        Schema::create('lms_quizzes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('lms_course_id')->constrained()->cascadeOnDelete();
            $table->string('title', 180);
            $table->unsignedInteger('attempt_limit')->default(1);
            $table->unsignedInteger('pass_basis_points')->default(5000);
            $table->boolean('randomize_questions')->default(false);
            $table->string('question_bank_checksum', 64);
            $table->string('status', 24)->default('draft')->index();
            $table->timestampsTz();
        });

        Schema::create('lms_quiz_attempts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('lms_quiz_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('student_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('attempt_number');
            $table->string('idempotency_key', 160);
            $table->string('status', 24)->default('in_progress')->index();
            $table->string('response_checksum', 64)->nullable();
            $table->unsignedInteger('score_basis_points')->nullable();
            $table->timestampTz('started_at');
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'idempotency_key']);
            $table->unique(['tenant_id', 'lms_quiz_id', 'student_id', 'attempt_number'], 'lms_quiz_attempt_identity');
        });

        Schema::create('lms_gradebook_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('academic_session_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('lms_course_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('student_id')->constrained()->cascadeOnDelete();
            $table->string('source_type', 32);
            $table->uuid('source_id');
            $table->unsignedInteger('score_basis_points');
            $table->unsignedInteger('grading_version');
            $table->string('status', 24)->default('draft')->index();
            $table->foreignUuid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'student_id', 'source_type', 'source_id'], 'lms_gradebook_source_identity');
        });

        Schema::create('live_provider_profiles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider', 32);
            $table->string('status', 24)->default('disabled')->index();
            $table->string('secret_reference', 180);
            $table->jsonb('capabilities')->default('[]');
            $table->unsignedInteger('configuration_version')->default(1);
            $table->timestampTz('verified_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'institution_id', 'campus_id', 'provider']);
        });

        Schema::create('live_class_sessions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('academic_session_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('lms_course_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('academic_section_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('live_provider_profile_id')->constrained()->restrictOnDelete();
            $table->string('external_event_key', 160);
            $table->string('provider', 32);
            $table->string('title', 180);
            $table->string('timezone', 80);
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('join_policy', 48)->default('enrolled_only');
            $table->string('recording_policy', 48)->default('disabled');
            $table->string('provider_meeting_id_hash', 64)->nullable();
            $table->string('status', 24)->default('scheduled')->index();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'external_event_key']);
        });

        Schema::create('live_class_attendance_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('live_class_session_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('student_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event_key', 160);
            $table->string('participant_reference_hash', 64);
            $table->string('event_type', 24);
            $table->string('source', 32);
            $table->string('payload_checksum', 64);
            $table->timestampTz('occurred_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'event_key']);
        });

        Schema::create('learning_discussions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('lms_course_id')->constrained()->cascadeOnDelete();
            $table->string('title', 180);
            $table->string('status', 24)->default('open')->index();
            $table->jsonb('moderation_policy')->default('{}');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });

        Schema::create('learning_discussion_posts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('learning_discussion_id')->constrained()->cascadeOnDelete();
            $table->string('author_type', 32);
            $table->uuid('author_id');
            $table->text('body');
            $table->string('body_checksum', 64);
            $table->string('moderation_status', 24)->default('visible')->index();
            $table->foreignUuid('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('moderated_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('communication_campaigns', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 160);
            $table->string('kind', 32);
            $table->string('template_key', 120);
            $table->string('content_checksum', 64);
            $table->jsonb('channels')->default('[]');
            $table->jsonb('audience_filters')->default('{}');
            $table->string('consent_basis', 80);
            $table->string('timezone', 80);
            $table->time('quiet_hours_start')->nullable();
            $table->time('quiet_hours_end')->nullable();
            $table->string('status', 24)->default('draft')->index();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampTz('scheduled_for')->nullable();
            $table->timestampsTz();
        });

        Schema::create('communication_deliveries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('communication_campaign_id')->constrained()->cascadeOnDelete();
            $table->string('recipient_type', 32);
            $table->uuid('recipient_id')->nullable();
            $table->string('channel', 24);
            $table->string('destination_hash', 64);
            $table->string('status', 24)->default('queued')->index();
            $table->string('provider_message_id_hash', 64)->nullable();
            $table->string('failure_code', 80)->nullable();
            $table->timestampTz('scheduled_for');
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->timestampTz('read_at')->nullable();
            $table->timestampsTz();
            $table->unique(
                ['tenant_id', 'communication_campaign_id', 'recipient_type', 'recipient_id', 'channel'],
                'communication_delivery_identity',
            );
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
    }

    /** @return list<string> */
    private function tenantTables(): array
    {
        return [
            'lms_courses',
            'lms_course_sections',
            'lms_learning_items',
            'lms_enrollments',
            'lms_assignments',
            'lms_submissions',
            'lms_quizzes',
            'lms_quiz_attempts',
            'lms_gradebook_entries',
            'live_provider_profiles',
            'live_class_sessions',
            'live_class_attendance_events',
            'learning_discussions',
            'learning_discussion_posts',
            'communication_campaigns',
            'communication_deliveries',
        ];
    }
};
