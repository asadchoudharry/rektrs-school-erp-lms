<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campus_safety_policy_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->unsignedInteger('version');
            $table->string('policy_key_hash', 64);
            $table->unsignedInteger('accountability_sla_minutes');
            $table->unsignedInteger('missing_person_sla_minutes');
            $table->string('incident_rules_checksum', 64);
            $table->string('reunification_rules_checksum', 64);
            $table->string('public_update_rules_checksum', 64);
            $table->string('requested_by_hash', 64);
            $table->string('approved_by_hash', 64)->nullable();
            $table->string('status', 32)->default('pending_approval');
            $table->timestampTz('effective_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'version']);
            $table->unique(['tenant_id', 'policy_key_hash']);
        });

        Schema::create('campus_safety_risk_plans', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('campus_id');
            $table->string('plan_key_hash', 64);
            $table->string('hazard_code', 48);
            $table->string('zone_roster_checksum', 64);
            $table->string('route_map_checksum', 64);
            $table->string('contact_tree_checksum', 64);
            $table->string('approved_by_hash', 64);
            $table->date('review_due_on');
            $table->string('status', 24)->default('active');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'plan_key_hash']);
            $table->index(['tenant_id', 'campus_id', 'hazard_code', 'status']);
        });

        Schema::create('campus_safety_drills', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('campus_id');
            $table->uuid('risk_plan_id');
            $table->string('drill_key_hash', 64);
            $table->string('drill_type', 48);
            $table->string('status', 24)->default('scheduled');
            $table->string('initiated_by_hash', 64);
            $table->timestampTz('scheduled_at');
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->string('completion_checksum', 64)->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'drill_key_hash']);
            $table->foreign('risk_plan_id')->references('id')->on('campus_safety_risk_plans')->restrictOnDelete();
        });

        Schema::create('campus_safety_drill_observations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('drill_id');
            $table->string('zone_code', 48);
            $table->unsignedInteger('expected_count');
            $table->unsignedInteger('accounted_count');
            $table->unsignedInteger('exception_count');
            $table->string('observer_hash', 64);
            $table->string('evidence_checksum', 64);
            $table->timestampTz('observed_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'drill_id', 'zone_code']);
            $table->foreign('drill_id')->references('id')->on('campus_safety_drills')->cascadeOnDelete();
        });

        Schema::create('campus_safety_incidents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('campus_id');
            $table->uuid('risk_plan_id');
            $table->string('incident_key_hash', 64);
            $table->string('incident_type', 48);
            $table->string('severity', 16);
            $table->string('command_state', 32)->default('opened');
            $table->string('commander_hash', 64);
            $table->string('summary_checksum', 64);
            $table->timestampTz('opened_at');
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'incident_key_hash']);
            $table->foreign('risk_plan_id')->references('id')->on('campus_safety_risk_plans')->restrictOnDelete();
            $table->index(['tenant_id', 'campus_id', 'command_state', 'severity']);
        });

        Schema::create('campus_safety_incident_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('incident_id');
            $table->unsignedInteger('sequence');
            $table->string('transition_code', 48);
            $table->string('actor_hash', 64);
            $table->string('evidence_checksum', 64);
            $table->timestampTz('occurred_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'incident_id', 'sequence']);
            $table->foreign('incident_id')->references('id')->on('campus_safety_incidents')->cascadeOnDelete();
        });

        Schema::create('campus_safety_accountability_snapshots', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('incident_id');
            $table->string('snapshot_key_hash', 64);
            $table->unsignedInteger('expected_count');
            $table->unsignedInteger('safe_count');
            $table->unsignedInteger('assisted_count');
            $table->unsignedInteger('missing_count');
            $table->unsignedInteger('unknown_count');
            $table->string('roster_checksum', 64);
            $table->string('captured_by_hash', 64);
            $table->timestampTz('captured_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'snapshot_key_hash']);
            $table->foreign('incident_id')->references('id')->on('campus_safety_incidents')->cascadeOnDelete();
        });

        Schema::create('campus_safety_missing_person_cases', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('incident_id');
            $table->uuid('source_snapshot_id');
            $table->string('person_reference_hash', 64);
            $table->string('assigned_to_hash', 64);
            $table->string('status', 24)->default('open');
            $table->string('resolution_checksum', 64)->nullable();
            $table->timestampTz('opened_at');
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'incident_id', 'person_reference_hash']);
            $table->foreign('incident_id')->references('id')->on('campus_safety_incidents')->cascadeOnDelete();
            $table->foreign('source_snapshot_id')->references('id')->on('campus_safety_accountability_snapshots')->restrictOnDelete();
        });

        Schema::create('campus_safety_reunification_sessions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('incident_id');
            $table->string('session_key_hash', 64);
            $table->string('site_code', 48);
            $table->string('guardian_rules_checksum', 64);
            $table->string('status', 24)->default('open');
            $table->timestampTz('opened_at');
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'session_key_hash']);
            $table->foreign('incident_id')->references('id')->on('campus_safety_incidents')->cascadeOnDelete();
        });

        Schema::create('campus_safety_reunification_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('session_id');
            $table->string('student_reference_hash', 64);
            $table->string('authority_reference_hash', 64);
            $table->string('authority_evidence_checksum', 64);
            $table->string('release_checksum', 64);
            $table->string('released_by_hash', 64);
            $table->timestampTz('released_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'session_id', 'student_reference_hash']);
            $table->foreign('session_id')->references('id')->on('campus_safety_reunification_sessions')->restrictOnDelete();
        });

        Schema::create('campus_safety_public_updates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('incident_id');
            $table->string('update_key_hash', 64);
            $table->string('audience_code', 48);
            $table->string('channel_set_checksum', 64);
            $table->string('message_checksum', 64);
            $table->string('approved_by_hash', 64);
            $table->timestampTz('issued_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'update_key_hash']);
            $table->foreign('incident_id')->references('id')->on('campus_safety_incidents')->cascadeOnDelete();
        });

        Schema::create('campus_safety_after_action_reviews', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('incident_id');
            $table->string('findings_checksum', 64);
            $table->string('actions_checksum', 64);
            $table->string('owner_hash', 64);
            $table->string('approved_by_hash', 64);
            $table->date('due_on');
            $table->timestampTz('closed_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'incident_id']);
            $table->foreign('incident_id')->references('id')->on('campus_safety_incidents')->restrictOnDelete();
        });

        Schema::create('campus_safety_reconciliations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('reconciliation_key_hash', 64);
            $table->string('snapshot_checksum', 64);
            $table->unsignedInteger('plan_count');
            $table->unsignedInteger('drill_count');
            $table->unsignedInteger('incident_count');
            $table->unsignedInteger('accountability_snapshot_count');
            $table->unsignedInteger('missing_person_count');
            $table->unsignedInteger('reunification_receipt_count');
            $table->unsignedInteger('public_update_count');
            $table->unsignedInteger('after_action_count');
            $table->unsignedInteger('control_count');
            $table->unsignedInteger('passed_control_count');
            $table->unsignedInteger('blocking_item_count');
            $table->string('verified_by_hash', 64);
            $table->timestampTz('verified_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'reconciliation_key_hash']);
        });

        Schema::create('campus_safety_audit_receipts', function (Blueprint $table): void {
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
            'campus_safety_policy_versions',
            'campus_safety_risk_plans',
            'campus_safety_drills',
            'campus_safety_drill_observations',
            'campus_safety_incidents',
            'campus_safety_incident_events',
            'campus_safety_accountability_snapshots',
            'campus_safety_missing_person_cases',
            'campus_safety_reunification_sessions',
            'campus_safety_reunification_receipts',
            'campus_safety_public_updates',
            'campus_safety_after_action_reviews',
            'campus_safety_reconciliations',
            'campus_safety_audit_receipts',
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
            'campus_safety_audit_receipts',
            'campus_safety_reconciliations',
            'campus_safety_after_action_reviews',
            'campus_safety_public_updates',
            'campus_safety_reunification_receipts',
            'campus_safety_reunification_sessions',
            'campus_safety_missing_person_cases',
            'campus_safety_accountability_snapshots',
            'campus_safety_incident_events',
            'campus_safety_incidents',
            'campus_safety_drill_observations',
            'campus_safety_drills',
            'campus_safety_risk_plans',
            'campus_safety_policy_versions',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
