<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curriculum_policy_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('policy_key_hash', 64);
            $table->unsignedInteger('version');
            $table->string('framework_rules_checksum', 64);
            $table->string('lesson_rules_checksum', 64);
            $table->string('observation_rules_checksum', 64);
            $table->string('requested_by_hash', 64);
            $table->string('approved_by_hash', 64)->nullable();
            $table->string('status', 24)->default('pending_approval');
            $table->timestampTz('effective_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'policy_key_hash']);
            $table->unique(['tenant_id', 'version']);
        });

        Schema::create('curriculum_frameworks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('framework_key_hash', 64);
            $table->string('authority_code', 64);
            $table->string('program_code', 64);
            $table->unsignedInteger('version');
            $table->string('content_checksum', 64);
            $table->string('status', 24)->default('draft');
            $table->string('created_by_hash', 64);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'framework_key_hash']);
            $table->unique(['tenant_id', 'authority_code', 'program_code', 'version']);
        });

        Schema::create('curriculum_outcomes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('framework_id');
            $table->string('outcome_key_hash', 64);
            $table->string('outcome_code', 64);
            $table->string('subject_code', 64);
            $table->string('stage_code', 64);
            $table->string('descriptor_checksum', 64);
            $table->string('assessment_rule_checksum', 64);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'outcome_key_hash']);
            $table->unique(['tenant_id', 'framework_id', 'outcome_code']);
            $table->foreign('framework_id')->references('id')->on('curriculum_frameworks')->restrictOnDelete();
        });

        Schema::create('curriculum_maps', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('map_key_hash', 64);
            $table->uuid('framework_id');
            $table->uuid('academic_session_id');
            $table->string('class_reference_hash', 64);
            $table->string('subject_code', 64);
            $table->unsignedInteger('version');
            $table->string('map_checksum', 64);
            $table->string('requested_by_hash', 64);
            $table->string('approved_by_hash', 64)->nullable();
            $table->string('status', 24)->default('pending_approval');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'map_key_hash']);
            $table->unique(['tenant_id', 'academic_session_id', 'class_reference_hash', 'subject_code', 'version']);
            $table->foreign('framework_id')->references('id')->on('curriculum_frameworks')->restrictOnDelete();
        });

        Schema::create('curriculum_units', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('curriculum_map_id');
            $table->string('unit_key_hash', 64);
            $table->unsignedInteger('sequence');
            $table->string('title_checksum', 64);
            $table->string('outcome_set_checksum', 64);
            $table->unsignedInteger('planned_minutes');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'unit_key_hash']);
            $table->unique(['tenant_id', 'curriculum_map_id', 'sequence']);
            $table->foreign('curriculum_map_id')->references('id')->on('curriculum_maps')->restrictOnDelete();
        });

        Schema::create('lesson_plans', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('curriculum_unit_id');
            $table->string('lesson_key_hash', 64);
            $table->unsignedInteger('version');
            $table->date('lesson_date');
            $table->unsignedInteger('planned_minutes');
            $table->string('objective_checksum', 64);
            $table->string('activity_checksum', 64);
            $table->string('assessment_checksum', 64);
            $table->string('prepared_by_hash', 64);
            $table->string('approved_by_hash', 64)->nullable();
            $table->string('status', 24)->default('draft');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'lesson_key_hash']);
            $table->unique(['tenant_id', 'curriculum_unit_id', 'lesson_date', 'version']);
            $table->foreign('curriculum_unit_id')->references('id')->on('curriculum_units')->restrictOnDelete();
        });

        Schema::create('lesson_plan_resources', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('lesson_plan_id');
            $table->string('resource_key_hash', 64);
            $table->string('resource_type', 32);
            $table->string('artifact_reference_hash', 64);
            $table->string('artifact_checksum', 64);
            $table->string('accessibility_checksum', 64);
            $table->string('scan_status', 24)->default('quarantined');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'resource_key_hash']);
            $table->foreign('lesson_plan_id')->references('id')->on('lesson_plans')->restrictOnDelete();
        });

        Schema::create('teaching_evidence', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('lesson_plan_id');
            $table->string('evidence_key_hash', 64);
            $table->string('delivery_status', 32);
            $table->unsignedInteger('actual_minutes');
            $table->string('attendance_snapshot_checksum', 64);
            $table->string('evidence_checksum', 64);
            $table->string('recorded_by_hash', 64);
            $table->timestampTz('occurred_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'evidence_key_hash']);
            $table->unique(['tenant_id', 'lesson_plan_id', 'occurred_at']);
            $table->foreign('lesson_plan_id')->references('id')->on('lesson_plans')->restrictOnDelete();
        });

        Schema::create('curriculum_homework_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('lesson_plan_id');
            $table->string('homework_reference_hash', 64);
            $table->string('outcome_set_checksum', 64);
            $table->string('rubric_checksum', 64);
            $table->timestampTz('due_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'lesson_plan_id', 'homework_reference_hash']);
            $table->foreign('lesson_plan_id')->references('id')->on('lesson_plans')->restrictOnDelete();
        });

        Schema::create('academic_observations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('lesson_plan_id');
            $table->string('observation_key_hash', 64);
            $table->string('observer_hash', 64);
            $table->string('teacher_hash', 64);
            $table->string('rubric_version', 32);
            $table->unsignedInteger('score_basis_points');
            $table->string('evidence_checksum', 64);
            $table->string('teacher_ack_status', 24)->default('pending');
            $table->timestampTz('observed_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'observation_key_hash']);
            $table->foreign('lesson_plan_id')->references('id')->on('lesson_plans')->restrictOnDelete();
        });

        Schema::create('coverage_recovery_plans', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('curriculum_map_id');
            $table->string('recovery_key_hash', 64);
            $table->string('gap_checksum', 64);
            $table->string('action_checksum', 64);
            $table->string('owner_hash', 64);
            $table->string('approved_by_hash', 64);
            $table->unsignedInteger('target_basis_points');
            $table->string('status', 24)->default('active');
            $table->date('due_on');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'recovery_key_hash']);
            $table->foreign('curriculum_map_id')->references('id')->on('curriculum_maps')->restrictOnDelete();
        });

        Schema::create('academic_calendar_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('event_key_hash', 64);
            $table->uuid('academic_session_id');
            $table->string('event_type', 40);
            $table->string('audience_checksum', 64);
            $table->string('event_checksum', 64);
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('timezone', 64);
            $table->string('status', 24)->default('published');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'event_key_hash']);
        });

        Schema::create('curriculum_reconciliations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('reconciliation_key_hash', 64);
            $table->string('snapshot_checksum', 64);
            $table->unsignedInteger('framework_count');
            $table->unsignedInteger('outcome_count');
            $table->unsignedInteger('map_count');
            $table->unsignedInteger('unit_count');
            $table->unsignedInteger('lesson_count');
            $table->unsignedInteger('teaching_evidence_count');
            $table->unsignedInteger('observation_count');
            $table->unsignedInteger('recovery_plan_count');
            $table->unsignedInteger('calendar_event_count');
            $table->unsignedInteger('control_count');
            $table->unsignedInteger('passed_control_count');
            $table->unsignedInteger('blocking_item_count');
            $table->string('verified_by_hash', 64);
            $table->timestampTz('verified_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'reconciliation_key_hash']);
        });

        Schema::create('curriculum_audit_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('event_code', 96);
            $table->string('aggregate_type', 48);
            $table->uuid('aggregate_id');
            $table->string('actor_hash', 64);
            $table->string('evidence_checksum', 64);
            $table->timestampTz('recorded_at');
            $table->timestampsTz();
            $table->index(['tenant_id', 'aggregate_type', 'aggregate_id']);
        });

        foreach ([
            'curriculum_policy_versions',
            'curriculum_frameworks',
            'curriculum_outcomes',
            'curriculum_maps',
            'curriculum_units',
            'lesson_plans',
            'lesson_plan_resources',
            'teaching_evidence',
            'curriculum_homework_links',
            'academic_observations',
            'coverage_recovery_plans',
            'academic_calendar_events',
            'curriculum_reconciliations',
            'curriculum_audit_receipts',
        ] as $table) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            DB::statement(
                "CREATE POLICY {$table}_tenant_isolation ON {$table}
                USING (tenant_id = nullif(current_setting('app.tenant_id', true), '')::uuid)
                WITH CHECK (tenant_id = nullif(current_setting('app.tenant_id', true), '')::uuid)",
            );
        }
    }

    public function down(): void
    {
        foreach ([
            'curriculum_audit_receipts',
            'curriculum_reconciliations',
            'academic_calendar_events',
            'coverage_recovery_plans',
            'academic_observations',
            'curriculum_homework_links',
            'teaching_evidence',
            'lesson_plan_resources',
            'lesson_plans',
            'curriculum_units',
            'curriculum_maps',
            'curriculum_outcomes',
            'curriculum_frameworks',
            'curriculum_policy_versions',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
