<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('family_engagement_policy_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('policy_key_hash', 64);
            $table->unsignedInteger('version');
            $table->unsignedInteger('request_sla_hours');
            $table->unsignedInteger('complaint_sla_hours');
            $table->unsignedInteger('appeal_window_days');
            $table->string('authority_rules_checksum', 64);
            $table->string('consent_rules_checksum', 64);
            $table->string('resolution_rules_checksum', 64);
            $table->string('requested_by_hash', 64);
            $table->string('approved_by_hash', 64)->nullable();
            $table->string('status', 32)->default('pending_approval');
            $table->timestampTz('effective_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'version']);
            $table->unique(['tenant_id', 'policy_key_hash']);
        });

        Schema::create('family_engagement_guardian_authorities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('campus_id')->nullable();
            $table->string('authority_key_hash', 64);
            $table->string('guardian_reference_hash', 64);
            $table->string('student_reference_hash', 64);
            $table->jsonb('allowed_purposes');
            $table->string('relationship_code', 48);
            $table->string('identity_evidence_checksum', 64);
            $table->string('authority_evidence_checksum', 64);
            $table->string('status', 24)->default('active');
            $table->timestampTz('verified_at');
            $table->timestampTz('expires_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'authority_key_hash']);
            $table->index(['tenant_id', 'student_reference_hash', 'status']);
        });

        Schema::create('family_engagement_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('campus_id')->nullable();
            $table->string('request_key_hash', 64);
            $table->uuid('authority_id');
            $table->string('student_reference_hash', 64);
            $table->string('request_type', 48);
            $table->string('summary_checksum', 64);
            $table->string('routing_code', 64);
            $table->string('priority', 24);
            $table->string('owner_reference_hash', 64)->nullable();
            $table->string('status', 32)->default('submitted');
            $table->timestampTz('submitted_at');
            $table->timestampTz('sla_due_at');
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'request_key_hash']);
            $table->foreign('authority_id')->references('id')->on('family_engagement_guardian_authorities')->restrictOnDelete();
            $table->index(['tenant_id', 'status', 'sla_due_at']);
        });

        Schema::create('family_engagement_request_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('request_id');
            $table->unsignedInteger('sequence');
            $table->string('transition_code', 48);
            $table->string('actor_hash', 64);
            $table->string('evidence_checksum', 64);
            $table->timestampTz('occurred_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'request_id', 'sequence']);
            $table->foreign('request_id')->references('id')->on('family_engagement_requests')->cascadeOnDelete();
        });

        Schema::create('family_engagement_appointments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('campus_id')->nullable();
            $table->string('appointment_key_hash', 64);
            $table->uuid('authority_id');
            $table->string('student_reference_hash', 64);
            $table->string('staff_reference_hash', 64);
            $table->string('purpose_code', 64);
            $table->string('channel', 24);
            $table->string('timezone', 64);
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('status', 24)->default('offered');
            $table->string('confirmation_checksum', 64)->nullable();
            $table->timestampTz('confirmed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'appointment_key_hash']);
            $table->foreign('authority_id')->references('id')->on('family_engagement_guardian_authorities')->restrictOnDelete();
            $table->index(['tenant_id', 'staff_reference_hash', 'starts_at']);
        });

        Schema::create('family_engagement_consent_campaigns', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('campaign_key_hash', 64);
            $table->string('purpose_code', 64);
            $table->unsignedInteger('version');
            $table->string('audience_checksum', 64);
            $table->string('notice_checksum', 64);
            $table->string('requested_by_hash', 64);
            $table->string('approved_by_hash', 64)->nullable();
            $table->string('status', 32)->default('pending_approval');
            $table->timestampTz('opens_at');
            $table->timestampTz('closes_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'campaign_key_hash']);
            $table->unique(['tenant_id', 'purpose_code', 'version']);
        });

        Schema::create('family_engagement_consent_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('campaign_id');
            $table->uuid('authority_id');
            $table->string('student_reference_hash', 64);
            $table->string('decision', 24);
            $table->string('notice_checksum', 64);
            $table->string('decision_checksum', 64);
            $table->timestampTz('decided_at');
            $table->timestampTz('withdrawn_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'campaign_id', 'authority_id', 'student_reference_hash'], 'family_consent_identity');
            $table->foreign('campaign_id')->references('id')->on('family_engagement_consent_campaigns')->restrictOnDelete();
            $table->foreign('authority_id')->references('id')->on('family_engagement_guardian_authorities')->restrictOnDelete();
        });

        Schema::create('family_engagement_complaints', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('campus_id')->nullable();
            $table->string('complaint_key_hash', 64);
            $table->uuid('authority_id');
            $table->string('student_reference_hash', 64);
            $table->string('category_code', 64);
            $table->string('severity', 24);
            $table->string('summary_checksum', 64);
            $table->string('submitted_by_hash', 64);
            $table->string('investigator_hash', 64);
            $table->string('status', 32)->default('under_review');
            $table->timestampTz('submitted_at');
            $table->timestampTz('sla_due_at');
            $table->timestampTz('decided_at')->nullable();
            $table->string('decision_checksum', 64)->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'complaint_key_hash']);
            $table->foreign('authority_id')->references('id')->on('family_engagement_guardian_authorities')->restrictOnDelete();
            $table->index(['tenant_id', 'status', 'sla_due_at']);
        });

        Schema::create('family_engagement_appeals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('complaint_id');
            $table->string('appeal_key_hash', 64);
            $table->string('grounds_checksum', 64);
            $table->string('requested_by_hash', 64);
            $table->string('reviewed_by_hash', 64);
            $table->string('decision', 24);
            $table->string('decision_checksum', 64);
            $table->timestampTz('requested_at');
            $table->timestampTz('decided_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'appeal_key_hash']);
            $table->foreign('complaint_id')->references('id')->on('family_engagement_complaints')->restrictOnDelete();
        });

        Schema::create('family_engagement_resolution_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('source_type', 32);
            $table->uuid('source_id');
            $table->string('resolution_code', 64);
            $table->string('resolution_checksum', 64);
            $table->string('resolved_by_hash', 64);
            $table->string('family_ack_status', 24);
            $table->string('ack_checksum', 64)->nullable();
            $table->timestampTz('resolved_at');
            $table->timestampTz('acknowledged_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'source_type', 'source_id']);
        });

        Schema::create('family_engagement_reconciliations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('reconciliation_key_hash', 64);
            $table->string('snapshot_checksum', 64);
            $table->unsignedInteger('authority_count');
            $table->unsignedInteger('request_count');
            $table->unsignedInteger('appointment_count');
            $table->unsignedInteger('campaign_count');
            $table->unsignedInteger('consent_receipt_count');
            $table->unsignedInteger('complaint_count');
            $table->unsignedInteger('appeal_count');
            $table->unsignedInteger('resolution_count');
            $table->unsignedInteger('control_count');
            $table->unsignedInteger('passed_control_count');
            $table->unsignedInteger('blocking_item_count');
            $table->string('verified_by_hash', 64);
            $table->timestampTz('verified_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'reconciliation_key_hash']);
        });

        Schema::create('family_engagement_audit_receipts', function (Blueprint $table): void {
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
            'family_engagement_policy_versions',
            'family_engagement_guardian_authorities',
            'family_engagement_requests',
            'family_engagement_request_events',
            'family_engagement_appointments',
            'family_engagement_consent_campaigns',
            'family_engagement_consent_receipts',
            'family_engagement_complaints',
            'family_engagement_appeals',
            'family_engagement_resolution_receipts',
            'family_engagement_reconciliations',
            'family_engagement_audit_receipts',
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
            'family_engagement_audit_receipts',
            'family_engagement_reconciliations',
            'family_engagement_resolution_receipts',
            'family_engagement_appeals',
            'family_engagement_complaints',
            'family_engagement_consent_receipts',
            'family_engagement_consent_campaigns',
            'family_engagement_appointments',
            'family_engagement_request_events',
            'family_engagement_requests',
            'family_engagement_guardian_authorities',
            'family_engagement_policy_versions',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
