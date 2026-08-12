<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wellbeing_policy_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('policy_key_hash', 64);
            $table->unsignedInteger('version');
            $table->unsignedInteger('clinical_retention_days');
            $table->unsignedInteger('safeguarding_retention_days');
            $table->string('safeguarding_thresholds_checksum', 64);
            $table->string('consent_rules_checksum', 64);
            $table->string('disclosure_rules_checksum', 64);
            $table->string('requested_by_hash', 64);
            $table->string('approved_by_hash', 64)->nullable();
            $table->string('status', 32)->default('pending_approval');
            $table->timestampTz('effective_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'version']);
            $table->unique(['tenant_id', 'policy_key_hash']);
        });

        Schema::create('wellbeing_medical_profiles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('campus_id')->nullable();
            $table->string('student_reference_hash', 64);
            $table->string('profile_checksum', 64);
            $table->string('emergency_protocol_checksum', 64);
            $table->string('access_tier', 32);
            $table->string('status', 24)->default('active');
            $table->timestampTz('reviewed_at');
            $table->timestampTz('expires_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'student_reference_hash']);
            $table->index(['tenant_id', 'campus_id', 'status']);
        });

        Schema::create('wellbeing_consent_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('student_reference_hash', 64);
            $table->string('guardian_reference_hash', 64);
            $table->string('purpose_code', 64);
            $table->string('consent_checksum', 64);
            $table->string('status', 24);
            $table->timestampTz('effective_at');
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'student_reference_hash', 'purpose_code', 'consent_checksum'], 'wellbeing_consent_identity');
        });

        Schema::create('wellbeing_clinic_encounters', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('campus_id')->nullable();
            $table->string('encounter_key_hash', 64);
            $table->string('student_reference_hash', 64);
            $table->string('recorded_by_hash', 64);
            $table->jsonb('symptom_codes');
            $table->string('action_code', 64);
            $table->string('disposition_code', 64);
            $table->string('note_checksum', 64);
            $table->string('guardian_notification_status', 32);
            $table->boolean('emergency_override')->default(false);
            $table->string('emergency_protocol_checksum', 64)->nullable();
            $table->timestampTz('occurred_at');
            $table->timestampTz('follow_up_due_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'encounter_key_hash']);
            $table->index(['tenant_id', 'campus_id', 'occurred_at']);
        });

        Schema::create('wellbeing_safeguarding_cases', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('campus_id')->nullable();
            $table->string('case_key_hash', 64);
            $table->string('subject_reference_hash', 64);
            $table->string('category_code', 64);
            $table->string('risk_level', 24);
            $table->string('summary_checksum', 64);
            $table->string('owner_reference_hash', 64);
            $table->string('opened_by_hash', 64);
            $table->string('approved_closure_by_hash', 64)->nullable();
            $table->string('status', 32)->default('open');
            $table->boolean('retention_hold')->default(false);
            $table->timestampTz('occurred_at');
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'case_key_hash']);
            $table->index(['tenant_id', 'risk_level', 'status']);
        });

        Schema::create('wellbeing_safeguarding_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('case_id');
            $table->unsignedInteger('sequence');
            $table->string('transition_code', 48);
            $table->string('actor_hash', 64);
            $table->string('evidence_checksum', 64);
            $table->timestampTz('occurred_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'case_id', 'sequence']);
            $table->foreign('case_id')->references('id')->on('wellbeing_safeguarding_cases')->cascadeOnDelete();
        });

        Schema::create('wellbeing_behaviour_incidents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('campus_id')->nullable();
            $table->string('incident_key_hash', 64);
            $table->string('student_reference_hash', 64);
            $table->string('category_code', 64);
            $table->string('severity', 24);
            $table->integer('points_delta');
            $table->string('description_checksum', 64);
            $table->string('reported_by_hash', 64);
            $table->string('reviewed_by_hash', 64)->nullable();
            $table->string('status', 32)->default('pending_review');
            $table->string('guardian_ack_status', 32)->default('not_required');
            $table->timestampTz('occurred_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'incident_key_hash']);
            $table->index(['tenant_id', 'student_reference_hash', 'occurred_at']);
        });

        Schema::create('wellbeing_intervention_plans', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('plan_key_hash', 64);
            $table->string('student_reference_hash', 64);
            $table->string('source_type', 32);
            $table->uuid('source_id');
            $table->string('objective_checksum', 64);
            $table->string('owner_reference_hash', 64);
            $table->string('requested_by_hash', 64);
            $table->string('approved_by_hash', 64)->nullable();
            $table->string('status', 32)->default('pending_approval');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->timestampTz('expires_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'plan_key_hash']);
            $table->index(['tenant_id', 'student_reference_hash', 'status']);
        });

        Schema::create('wellbeing_intervention_reviews', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('plan_id');
            $table->unsignedInteger('sequence');
            $table->string('outcome_code', 48);
            $table->string('reviewed_by_hash', 64);
            $table->string('evidence_checksum', 64);
            $table->timestampTz('occurred_at');
            $table->timestampTz('next_review_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'plan_id', 'sequence']);
            $table->foreign('plan_id')->references('id')->on('wellbeing_intervention_plans')->cascadeOnDelete();
        });

        Schema::create('wellbeing_disclosure_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('aggregate_type', 48);
            $table->uuid('aggregate_id');
            $table->string('purpose_code', 64);
            $table->string('recipient_role_code', 64);
            $table->string('actor_hash', 64);
            $table->string('fields_checksum', 64);
            $table->string('policy_checksum', 64);
            $table->timestampTz('expires_at');
            $table->timestampsTz();
            $table->index(['tenant_id', 'aggregate_type', 'aggregate_id']);
        });

        Schema::create('wellbeing_reconciliations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('reconciliation_key_hash', 64);
            $table->string('snapshot_checksum', 64);
            $table->unsignedInteger('medical_profile_count');
            $table->unsignedInteger('consent_count');
            $table->unsignedInteger('clinic_encounter_count');
            $table->unsignedInteger('safeguarding_case_count');
            $table->unsignedInteger('behaviour_incident_count');
            $table->unsignedInteger('intervention_plan_count');
            $table->unsignedInteger('control_count');
            $table->unsignedInteger('passed_control_count');
            $table->unsignedInteger('blocking_item_count');
            $table->string('verified_by_hash', 64);
            $table->timestampTz('verified_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'reconciliation_key_hash']);
        });

        Schema::create('wellbeing_audit_receipts', function (Blueprint $table): void {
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

        $tables = [
            'wellbeing_policy_versions',
            'wellbeing_medical_profiles',
            'wellbeing_consent_receipts',
            'wellbeing_clinic_encounters',
            'wellbeing_safeguarding_cases',
            'wellbeing_safeguarding_events',
            'wellbeing_behaviour_incidents',
            'wellbeing_intervention_plans',
            'wellbeing_intervention_reviews',
            'wellbeing_disclosure_receipts',
            'wellbeing_reconciliations',
            'wellbeing_audit_receipts',
        ];

        foreach ($tables as $table) {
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
            'wellbeing_audit_receipts',
            'wellbeing_reconciliations',
            'wellbeing_disclosure_receipts',
            'wellbeing_intervention_reviews',
            'wellbeing_intervention_plans',
            'wellbeing_behaviour_incidents',
            'wellbeing_safeguarding_events',
            'wellbeing_safeguarding_cases',
            'wellbeing_clinic_encounters',
            'wellbeing_consent_receipts',
            'wellbeing_medical_profiles',
            'wellbeing_policy_versions',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
